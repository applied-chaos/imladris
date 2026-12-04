<?php

declare(strict_types=1);

namespace App\Stix;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Evidence\CustodyEntry;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Records\Markings;
use App\Records\Record;
use stdClass;
use Symfony\Component\Mime\MimeTypes;

/**
 * The Citations behind exported claims. Evidence enters the bundle only when a claim that is exported cites it, and
 * only when it is neither Restricted nor above the Export Ceiling; a Citation to anything else is left out and counted.
 */
final class Citer
{
    /** @var array<string, Evidence> */
    private array $evidence = [];

    /** @var array<string, Evidence> */
    private array $admitted;

    /** @var array<string, string> evidence id to its STIX id, once exported */
    private array $exported = [];

    public function __construct(private readonly Run $run)
    {
        foreach (Evidence::query()->where('incident_id', $run->incident->id)->get() as $item) {
            $this->evidence[$item->id] = $item;
        }
        $this->admitted = $run->ceiling->evidence(array_keys($this->evidence));
    }

    /** @return list<string> ids of the Evidence only named members may read */
    public function restricted(): array
    {
        return array_keys(EvidenceAccess::named(array_keys($this->evidence)));
    }

    /**
     * The Citations of one claim as the claim extension carries them, with the STIX ids of the Evidence they rest on.
     *
     * @return array{citations: list<array<string, mixed>>, withheld: int, refs: list<string>}
     */
    public function of(ClaimType $type, string $claimId): array
    {
        $citations = [];
        $refs = [];
        $withheld = 0;
        foreach (Citation::query()->where('claim_type', $type)->where('claim_id', $claimId)->orderBy('created_at')->orderBy('id')->get() as $citation) {
            $item = $this->admitted[$citation->evidence_id] ?? null;
            if ($item === null) {
                $withheld++;

                continue;
            }
            $ref = $this->export($item);
            $refs[] = $ref;
            $citations[] = ['evidence_ref' => $ref, 'evidence' => $item->code, 'sha256' => $item->sha256, 'stance' => $citation->stance->value, 'locator' => $citation->locator, 'excerpt' => $citation->excerpt];
        }
        $this->run->citationsWithheld += $withheld;

        return ['citations' => $citations, 'withheld' => $withheld, 'refs' => array_values(array_unique($refs))];
    }

    /**
     * What the claim extension of a record holds: its code, PAP and Citations, plus whatever the kind of claim adds.
     *
     * @param  array<string, mixed>  $extra
     * @return array{body: array<string, mixed>, refs: list<string>}
     */
    public function claim(Record $record, ClaimType $type, array $extra = []): array
    {
        $cited = $this->of($type, $record->id);

        return [
            'body' => [
                'code' => $record->getAttribute('code'),
                'pap' => Markings::pap($record, $this->run->incident)->value,
                ...$extra,
                ...($cited['citations'] === [] ? [] : ['citations' => $cited['citations']]),
                'citations_withheld' => $cited['withheld'],
            ],
            'refs' => $cited['refs'],
        ];
    }

    private function export(Evidence $item): string
    {
        if (isset($this->exported[$item->id])) {
            return $this->exported[$item->id];
        }
        $custody = CustodyEntry::query()->where('evidence_id', $item->id)->orderBy('id')->get();
        $actions = [];
        foreach ($custody as $entry) {
            $actions[$entry->action->value] = ($actions[$entry->action->value] ?? 0) + 1;
        }
        $extension = strtolower(pathinfo($item->filename ?? '', PATHINFO_EXTENSION));
        $id = Ids::own(Extensions::EVIDENCE, $item->id);
        $object = $this->run->withExtension([
            ...$this->run->common($item, Extensions::EVIDENCE, $id),
            'name' => $item->title,
            'description' => $item->description,
            'evidence_type' => $item->type->value,
            'hashes' => ['SHA-256' => $item->sha256],
            'size' => $item->size_bytes,
            'media_type' => ($extension === '' ? null : (MimeTypes::getDefault()->getMimeTypes($extension)[0] ?? null)) ?? 'application/octet-stream',
            'collected_at' => Run::time($item->collected_at),
            'source_system' => $item->source_system,
            'collection_method' => $item->collection_method,
            'custody' => [
                'entries' => $custody->count(),
                'hash_verified' => $custody->contains(static fn (CustodyEntry $e): bool => $e->hash_verified),
                'first_at' => $custody->isEmpty() ? null : Run::time($custody->first()->occurred_at ?? $item->collected_at),
                'last_at' => $custody->isEmpty() ? null : Run::time($custody->last()->occurred_at ?? $item->collected_at),
                'actions' => $actions === [] ? new stdClass : $actions,
            ],
        ], Extensions::EVIDENCE, 'new-sdo');

        return $this->exported[$item->id] = $this->run->add($object);
    }
}
