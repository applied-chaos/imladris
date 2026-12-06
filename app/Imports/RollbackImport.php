<?php

declare(strict_types=1);

namespace App\Imports;

use App\Actions\CourseOfActionTarget;
use App\Citations\Citation;
use App\Data\ImportDependentData;
use App\Findings\CitationTarget;
use App\Findings\Finding;
use App\Findings\FindingCitation;
use App\Http\CodedConflict;
use App\Incidents\Incident;
use App\Indicators\IndicatorLink;
use App\Models\Principal;
use App\Observations\Observation;
use App\Observations\Observations;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\Records\Record;
use App\ReferenceData\LinkSource;
use App\ReferenceData\ReferenceLink;
use App\Tags\TagUse;
use App\Timeline\ClockSkew;
use App\Timeline\Event;
use App\Timeline\EventLink;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Rolling an Import back (ADR 0005, 0020): the records it created become tombstones sharing one timestamp, along with what
 * hangs off them, so each can be restored on its own. Evidence is never part of an Import and is never touched.
 */
final class RollbackImport
{
    private const string EFFECT = 'cited record tombstoned';

    private const string BLOCKS = 'blocks the rollback';

    public function __construct(private readonly RecordHandlers $handlers, private readonly ImportLedger $ledger, private readonly Observations $observations) {}

    /** @return array{counts: array<string, int>, total: int, dependents: list<ImportDependentData>} */
    public function preview(Incident $incident, Import $import): array
    {
        $rows = $this->created($import);

        return [
            'counts' => $this->counts($rows),
            'total' => $rows->count(),
            'dependents' => array_map(static fn (array $f): ImportDependentData => $f[1], $this->dependents($incident, array_values($rows->all()))),
        ];
    }

    /**
     * The root and every Import that depends on it (ADR 0039), newest first, with each one's counts; plus the live claims no Import
     * in the set created that rest on what it would tombstone.
     *
     * @return array{imports: list<array{import: Import, counts: array<string, int>, total: int}>, blockers: list<ImportDependentData>}
     */
    public function plan(Incident $incident, Import $root): array
    {
        $set = [$root->id => $root];
        $candidates = Import::query()->where('incident_id', $incident->id)->where('status', ImportRunStatus::Succeeded)
            ->whereNull('rolled_back_at')->whereKeyNot($root->id)->get()->keyBy('id');
        $creators = [];
        foreach (ImportRecord::query()->whereIn('import_id', $candidates->keys()->all())->where('outcome', Outcome::Created)->get(['record_id', 'import_id']) as $row) {
            $creators[$row->record_id] = $row->import_id;
        }
        do {
            $created = ImportRecord::query()->whereIn('import_id', array_keys($set))->where('outcome', Outcome::Created)->get();
            $found = $this->dependents($incident, array_values($created->all()));
            $joining = [];
            foreach (ImportRecord::query()->whereIn('import_id', $candidates->keys()->all())->whereIn('record_id', $created->pluck('record_id')->all())->get(['import_id']) as $row) {
                $joining[$row->import_id] = true;
            }
            foreach ($found as [$id]) {
                if (isset($creators[$id])) {
                    $joining[$creators[$id]] = true;
                }
            }
            $joined = false;
            foreach (array_keys($joining) as $id) {
                $import = $candidates->pull($id);
                if ($import instanceof Import) {
                    $set[$import->id] = $import;
                    $joined = true;
                }
            }
        } while ($joined);

        $imports = array_values($set);
        usort($imports, static fn (Import $a, Import $b): int => self::number($b) <=> self::number($a));
        $blockers = array_map(static fn (array $f): ImportDependentData => $f[1], $found);
        usort($blockers, static fn (ImportDependentData $a, ImportDependentData $b): int => [$a->claim, $a->cites] <=> [$b->claim, $b->cites]);

        return [
            'imports' => array_map(function (Import $import): array {
                $rows = $this->created($import);

                return ['import' => $import, 'counts' => $this->counts($rows), 'total' => $rows->count()];
            }, $imports),
            'blockers' => array_map(static fn (ImportDependentData $d): ImportDependentData => new ImportDependentData($d->claim, $d->kind, $d->author, $d->author_kind, $d->cites, self::BLOCKS), $blockers),
        ];
    }

    /**
     * Rolls the root back with every Import that depends on it, newest first, at one time, as one audited operation (ADR 0039).
     *
     * @throws ConflictHttpException
     * @throws CodedConflict while a claim no Import in the set created rests on it
     */
    public function rollbackWithDependents(Incident $incident, Import $root, Principal $by): ImportRollback
    {
        return DB::transaction(function () use ($incident, $root, $by): ImportRollback {
            Import::query()->where('incident_id', $incident->id)->orderBy('code')->lockForUpdate()->get();
            $this->ensureRollable(Import::query()->findOrFail($root->id));
            $plan = $this->plan($incident, $root);
            if ($plan['blockers'] !== []) {
                $codes = array_values(array_unique(array_map(static fn (ImportDependentData $d): string => $d->claim, $plan['blockers'])));

                throw new CodedConflict('Withdraw or re-point '.implode(', ', $codes).' first: '.(count($codes) === 1 ? 'it rests' : 'they rest').' on records this rollback would tombstone', $codes);
            }
            $at = Date::now();
            $rollback = ImportRollback::query()->create([
                'incident_id' => $incident->id,
                'author_id' => $by->id,
                'root_code' => $root->code,
                'import_codes' => array_map(static fn (array $p): string => $p['import']->code, $plan['imports']),
                'rolled_back_at' => $at,
            ]);
            foreach ($plan['imports'] as $p) {
                $this->tombstoneImport(Import::query()->findOrFail($p['import']->id), $at, $by, $rollback->id);
            }

            return $rollback;
        });
    }

    /** @throws ConflictHttpException */
    public function rollback(Import $import, Principal $by): Import
    {
        return DB::transaction(function () use ($import, $by): Import {
            $locked = Import::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            $this->ensureRollable($locked);

            return $this->tombstoneImport($locked, Date::now(), $by, null);
        });
    }

    /** @throws ConflictHttpException */
    private function ensureRollable(Import $import): void
    {
        if ($import->rolled_back_at !== null) {
            throw new ConflictHttpException("{$import->code} is already rolled back");
        }
        if ($import->status !== ImportRunStatus::Succeeded) {
            throw new ConflictHttpException("{$import->code} is {$import->status->value}; there is nothing to roll back");
        }
    }

    private function tombstoneImport(Import $locked, CarbonInterface $at, Principal $by, ?string $rollbackId): Import
    {
        foreach ($this->ledger->rows([$locked->id]) as $row) {
            if ($row->outcome === Outcome::Created) {
                $record = $this->handlers->for($row->record_type)->model()::query()->find($row->record_id);
                if ($record !== null) {
                    $this->tombstone($record, $at, $by);
                }
                foreach ($this->handlers->for($row->record_type)->children($record ?? $this->trashed($row)) as $child) {
                    $this->tombstone($child, $at, $by);
                }
                foreach ($this->tagUses($row) as $use) {
                    $this->tombstone($use, $at, $by);
                }
            }
            foreach ($this->added($row) as $child) {
                $this->tombstone($child, $at, $by);
            }
        }

        return $locked->change($locked->version, ['rolled_back_at' => $at, 'rolled_back_by' => $by->id, 'rollback_id' => $rollbackId], $by);
    }

    /**
     * Brings one rolled-back record back with the children the rollback took.
     *
     * @throws NotFoundHttpException
     * @throws ConflictHttpException
     */
    public function restore(Incident $incident, Import $import, string $code, Principal $by): ImportRecord
    {
        $row = ImportRecord::query()->where('import_id', $import->id)->where('code', $code)->where('outcome', Outcome::Created)->first();
        $at = $import->rolled_back_at;
        if ($row === null || $at === null) {
            throw new NotFoundHttpException('Rolled-back record not found in this Import');
        }

        return DB::transaction(function () use ($incident, $row, $at, $by): ImportRecord {
            $handler = $this->handlers->for($row->record_type);
            $record = $this->trashed($row);
            if ($record->deleted_at === null) {
                throw new ConflictHttpException("{$row->code} is not rolled back");
            }
            if ($record instanceof Observation) {
                $this->observations->ensureKeyFree($incident, $record->kind, $record->natural_key, null);
            }
            $gone = Observation::onlyTrashed()->whereIn('id', $handler->needs($record))->orderBy('code')->get()->map(static fn (Observation $o): string => $o->code)->all();
            if ($gone !== []) {
                throw new CodedConflict('Restore '.implode(', ', $gone).' first', array_values($gone));
            }
            if ($record instanceof ReferenceLink && $record->source_type !== LinkSource::Observation) {
                $source = $record->source_type === LinkSource::Event ? Event::onlyTrashed()->find($record->source_id) : Finding::onlyTrashed()->find($record->source_id);
                if ($source !== null) {
                    throw new CodedConflict("Restore {$source->code} first", [$source->code]);
                }
            }
            $this->revive($record, $by);
            foreach ($handler->children($record) as $child) {
                if ($child->deleted_at?->equalTo($at) === true) {
                    $this->revive($child, $by);
                }
            }
            foreach ($this->tagUses($row) as $use) {
                if ($use->deleted_at?->equalTo($at) === true) {
                    $this->revive($use, $by);
                }
            }

            return $row;
        });
    }

    /**
     * @param  Collection<int, ImportRecord>  $rows
     * @return array<string, int>
     */
    private function counts(Collection $rows): array
    {
        $counts = [];
        foreach ($this->handlers->ordered() as $handler) {
            $n = $rows->filter(static fn (ImportRecord $r): bool => $r->record_type === $handler->type())->count();
            if ($n > 0) {
                $counts[$handler->type()->value] = $n;
            }
        }

        return $counts;
    }

    private static function number(Import $import): int
    {
        return (int) substr($import->code, 3);
    }

    /** @return Collection<int, ImportRecord> */
    private function created(Import $import): Collection
    {
        return $this->ledger->rows([$import->id])->filter(static fn (ImportRecord $r): bool => $r->outcome === Outcome::Created)->values();
    }

    private function trashed(ImportRecord $row): Record
    {
        $model = $this->handlers->for($row->record_type)->model();

        return $model::withTrashed()->findOrFail($row->record_id);
    }

    /** @return list<TagUse> */
    private function tagUses(ImportRecord $row): array
    {
        $uses = TagUse::withTrashed()->where('taggable_id', $row->record_id)->get();
        foreach ($uses as $use) {
            $use->recordCode = $row->code;
        }

        return array_values($uses->all());
    }

    /** @return list<Record> */
    private function added(ImportRecord $row): array
    {
        if ($row->added === []) {
            return [];
        }

        return [
            ...Citation::query()->whereIn('id', $row->added)->get()->all(),
            ...FindingCitation::query()->whereIn('id', $row->added)->get()->all(),
            ...TagUse::query()->whereIn('id', $row->added)->get()->all(),
        ];
    }

    private function tombstone(Record $record, CarbonInterface $at, Principal $by): void
    {
        if ($record->deleted_at === null) {
            $record->change($record->version, ['deleted_at' => $at], $by);
        }
    }

    private function revive(Record $record, Principal $by): void
    {
        $record->forceFill(['deleted_at' => null, 'author_id' => $by->id])->save();
    }

    /**
     * Live claims outside the given created records that point at them, each with its record id.
     *
     * @param  list<ImportRecord>  $created
     * @return list<array{0: string, 1: ImportDependentData}>
     */
    private function dependents(Incident $incident, array $created): array
    {
        $ids = [];
        $codes = [];
        foreach ($created as $row) {
            $ids[$row->record_type->value][] = $row->record_id;
            $codes[$row->record_id] = $row->code;
        }
        $mine = static fn (string $type): array => $ids[$type] ?? [];
        $found = [];
        $add = static function (string $id, string $claim, string $kind, ?string $author, string $cites) use (&$found): void {
            $found["{$claim}|{$cites}"] = [$claim, $kind, (string) $author, $cites, $id];
        };

        $observations = $mine('observation');
        if ($observations !== []) {
            foreach (Relationship::query()->where('incident_id', $incident->id)->whereNotIn('id', $mine('relationship'))
                ->where(static fn ($q) => $q->whereIn('source_id', $observations)->orWhereIn('target_id', $observations))->get() as $r) {
                $add($r->id, $r->code, 'relationship', $r->author_id, $codes[in_array($r->source_id, $observations, true) ? $r->source_id : $r->target_id]);
            }
            foreach (Verdict::query()->where('incident_id', $incident->id)->whereNotIn('id', $mine('verdict'))->whereIn('observation_id', $observations)->get() as $v) {
                $add($v->id, $v->code, 'verdict', $v->author_id, $codes[$v->observation_id]);
            }
            foreach (EventLink::query()->where('incident_id', $incident->id)->whereIn('observation_id', $observations)->whereNotIn('event_id', $mine('event'))->get() as $link) {
                $event = Event::query()->find($link->event_id);
                if ($event !== null) {
                    $add($event->id, $event->code, 'event', $event->author_id, $codes[$link->observation_id]);
                }
            }
            foreach (ClockSkew::query()->where('incident_id', $incident->id)->whereNotIn('id', $mine('clock_skew'))->whereIn('host_id', $observations)->get() as $skew) {
                $add($skew->id, $skew->code, 'clock_skew', $skew->author_id, $codes[$skew->host_id]);
            }
            foreach (ReferenceLink::query()->where('incident_id', $incident->id)->whereNotIn('id', $mine('reference_link'))
                ->where('source_type', LinkSource::Observation)->whereIn('source_id', $observations)->get() as $l) {
                $add($l->id, $l->code, 'reference_link', $l->author_id, $codes[$l->source_id]);
            }
            foreach (CourseOfActionTarget::query()->with('action')->where('incident_id', $incident->id)->whereIn('observation_id', $observations)->whereNotIn('course_of_action_id', $mine('course_of_action'))->get() as $target) {
                $add($target->action->id, $target->action->code, 'course_of_action', $target->action->author_id, $codes[(string) $target->observation_id]);
            }
            foreach (IndicatorLink::query()->with('indicator')->where('incident_id', $incident->id)->whereIn('observation_id', $observations)->whereNotIn('indicator_id', $mine('indicator'))->get() as $link) {
                $add($link->indicator->id, $link->indicator->code, 'indicator', $link->indicator->author_id, $codes[(string) $link->observation_id]);
            }
        }
        foreach (CitationTarget::cases() as $target) {
            $wanted = $mine($target->value);
            if ($wanted === []) {
                continue;
            }
            foreach (FindingCitation::query()->where('incident_id', $incident->id)->where('target_type', $target)->whereIn('target_id', $wanted)->get() as $link) {
                $finding = Finding::query()->find($link->finding_id);
                if ($finding !== null && ! in_array($finding->id, $mine('finding'), true)) {
                    $add($finding->id, $finding->code, 'finding', $finding->author_id, $codes[$link->target_id]);
                }
            }
        }

        $people = Principal::query()->whereIn('id', array_values(array_unique(array_map(static fn (array $f): string => $f[2], array_values($found)))))->get()->keyBy('id');

        return array_map(static function (array $f) use ($people): array {
            $person = $people->get($f[2]);

            return [$f[4], new ImportDependentData($f[0], $f[1], $person instanceof Principal ? $person->username : '', $person instanceof Principal ? $person->kind->value : '', $f[3], self::EFFECT)];
        }, array_values($found));
    }
}
