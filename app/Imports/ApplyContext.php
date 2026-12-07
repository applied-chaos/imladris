<?php

declare(strict_types=1);

namespace App\Imports;

use App\Incidents\Incident;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Observations\Kind;
use App\Records\Record;
use App\Records\ReviewState;
use Closure;

/** The state shared by the handlers while one bundle is applied: who is importing where, and what each bundle id became. */
final class ApplyContext
{
    /** @var array<string, Resolved> */
    private array $resolved = [];

    /** @var array<string, ImportRecord> */
    private array $ledger = [];

    /** @var array<string, true> */
    private array $failed = [];

    private int $position = 0;

    /** @var array<string, array<string, string>> per Observation kind, folded name to the lowest code bearing it */
    private array $folded = [];

    /** @param array<string, BundleRecord> $records the bundle's records by bundle id */
    public function __construct(
        public readonly Incident $incident,
        public readonly Import $import,
        public readonly Principal $author,
        public readonly array $records,
        private readonly MarkingPolicy $markings,
    ) {}

    /**
     * The lowest code already holding this folded name, then $code joins the index.
     * $stored is called at most once per kind per bundle.
     *
     * @param  Closure(): iterable<array{string, string}>  $stored  (folded name, code) of the live Observations stored before $code
     */
    public function foldedTwin(Kind $kind, string $folded, string $code, Closure $stored): ?string
    {
        if (! isset($this->folded[$kind->value])) {
            $this->folded[$kind->value] = [];
            foreach ($stored() as [$name, $other]) {
                $this->fold($kind, $name, $other);
            }
        }
        $twin = $this->folded[$kind->value][$folded] ?? null;
        $this->fold($kind, $folded, $code);

        return $twin;
    }

    private function fold(Kind $kind, string $name, string $code): void
    {
        $held = $this->folded[$kind->value][$name] ?? null;
        if ($held === null || strcmp($code, $held) < 0) {
            $this->folded[$kind->value][$name] = $code;
        }
    }

    public function fail(string $localId): void
    {
        $this->failed[$localId] = true;
    }

    public function failed(string $localId): bool
    {
        return isset($this->failed[$localId]);
    }

    public function resolved(string $localId): ?Resolved
    {
        return $this->resolved[$localId] ?? null;
    }

    public function entry(string $localId): ?ImportRecord
    {
        return $this->ledger[$localId] ?? null;
    }

    /**
     * A bundle id becomes the code of the record it names; anything else must already be a record code.
     *
     * @throws RecordError
     */
    public function ref(string $value, RecordType ...$allowed): string
    {
        if (isset($this->records[$value])) {
            if ($this->failed($value)) {
                throw new RecordError("refers to {$value}, which failed");
            }
            $found = $this->resolved[$value] ?? throw new RecordError("refers to {$value}, which is not available yet");
            if (! in_array($found->type, $allowed, true)) {
                throw new RecordError("{$value} is a {$found->type->value}, not a ".implode(' or ', array_map(static fn (RecordType $t): string => $t->value, $allowed)));
            }

            return $found->code;
        }
        if (preg_match('/^[A-Z]{2,3}-\d+$/', $value) !== 1) {
            throw new RecordError("{$value} is neither a record in this bundle nor a record code");
        }

        return $value;
    }

    public function note(string $localId, RecordType $type, Applied $applied): void
    {
        $this->resolved[$localId] = new Resolved($type, $applied->code, $applied->record->id);
        $this->ledger[$localId] = ImportRecord::query()->create([
            'incident_id' => $this->incident->id,
            'import_id' => $this->import->id,
            'record_type' => $type,
            'record_id' => $applied->record->id,
            'code' => $applied->code,
            'local_id' => $localId,
            'outcome' => $applied->outcome,
            'warnings' => $applied->warnings,
            'added' => $applied->added,
            'position' => $this->position++,
        ]);
    }

    /**
     * Stores the Review State and markings a created record carries and returns it. A human Import may bring `proposed` or
     * `rejected` as exported elsewhere; an Agent's claims keep the state they started with (ADR 0003).
     *
     * @throws RecordError
     */
    public function settle(Record $created, BundleRecord $record): Record
    {
        $changes = $this->markings->overrides($this->incident, $this->author, $record);
        $state = ReviewState::from($record->string('review_state', ReviewState::Accepted->value));
        if ($state !== ReviewState::Accepted && $this->author->kind === PrincipalKind::Human) {
            $changes['review_state'] = $state;
        }

        return $changes === [] ? $created : $created->change($created->version, $changes, $this->author);
    }
}
