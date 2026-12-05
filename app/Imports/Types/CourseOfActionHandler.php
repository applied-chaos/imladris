<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Actions\CourseOfAction;
use App\Actions\CourseOfActions;
use App\Actions\CourseOfActionTarget;
use App\Actions\NewCourseOfAction;
use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\BundleRecord;
use App\Imports\Outcome;
use App\Imports\RecordType;
use App\Records\Record;

/**
 * Courses of Action (ADR 0032). An existing action is matched on its lower-cased name plus the sorted target codes; the
 * Review State rule is the same as for every claim (a human Import may bring `proposed` or `rejected`, an Agent's start `proposed`).
 */
final class CourseOfActionHandler extends RecordHandler
{
    public function __construct(private readonly CourseOfActions $actions) {}

    public function type(): RecordType
    {
        return RecordType::CourseOfAction;
    }

    public function model(): string
    {
        return CourseOfAction::class;
    }

    public function claimType(): ClaimType
    {
        return ClaimType::CourseOfAction;
    }

    public function apply(BundleRecord $record, ApplyContext $ctx): Applied
    {
        $targets = array_map(function (array $t) use ($ctx): array {
            $code = is_string($t['code'] ?? null) ? $t['code'] : '';

            return [...$t, 'code' => isset($ctx->records[$code]) ? $ctx->ref($code, RecordType::Observation) : $code];
        }, $record->maps('targets'));
        $new = NewCourseOfAction::fromInput([
            'name' => $record->string('name'),
            'description' => $record->string('description'),
            'status' => $record->string('status', 'planned'),
            'owner' => $record->optionalString('owner'),
            'due' => $record->optionalString('due'),
            'done_at' => $record->optionalString('done_at'),
            'confidence' => $record->optionalInt('confidence'),
            'targets' => $targets,
            'citations' => $record->maps('citations'),
        ]);

        $key = $this->key($new->name, array_map(static fn ($t): string => $t->code, $new->targets));
        $same = CourseOfAction::query()->with(['targets.observation', 'targets.reference'])->where('incident_id', $ctx->incident->id)->whereRaw('lower(name) = ?', [mb_strtolower(trim($new->name))])->orderBy('code')->get()
            ->first(fn (CourseOfAction $a): bool => $this->key($a->name, $a->targets->map(static fn (CourseOfActionTarget $t): string => $t->observation->code ?? $t->reference->external_id ?? $t->reference->code ?? '')->all()) === $key);
        if ($same !== null) {
            return $this->matched($same, $same->code, $record, $ctx);
        }

        $created = $this->actions->record($ctx->incident, $new, $ctx->author);
        $settled = $ctx->settle($created, $record);
        assert($settled instanceof CourseOfAction);

        return new Applied($settled, $settled->code, Outcome::Created);
    }

    public function describe(array $ids): array
    {
        return $this->column(CourseOfAction::withTrashed()->whereIn('id', $ids)->pluck('name', 'id')->all());
    }

    /** @return list<Record> */
    public function children(Record $record): array
    {
        return [
            ...Citation::withTrashed()->on(ClaimType::CourseOfAction, $record->id)->get()->all(),
            ...CourseOfActionTarget::withTrashed()->where('course_of_action_id', $record->id)->get()->all(),
        ];
    }

    public function needs(Record $record): array
    {
        return array_values(array_filter(array_map(static fn (mixed $id): ?string => is_string($id) ? $id : null, CourseOfActionTarget::withTrashed()->where('course_of_action_id', $record->id)->pluck('observation_id')->all())));
    }

    /** @param array<int, string> $codes */
    private function key(string $name, array $codes): string
    {
        sort($codes);

        return mb_strtolower(trim($name))."\n".implode("\n", array_unique($codes));
    }
}
