<?php

declare(strict_types=1);

namespace App\Vulnerabilities;

use App\Http\Api\ApiException;
use App\Revisions\RevisionContext;
use App\Revisions\Revisions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use LogicException;

/** The shared Vulnerability catalogue (glossary: Vulnerability). Stateless. Every change is a new immutable Revision (ADR 0041). */
final class Vulnerabilities
{
    public function __construct(private readonly Revisions $revisions) {}

    /** @throws VulnerabilityExists */
    public function record(VulnerabilityPayload $payload, RevisionContext $context): Vulnerability
    {
        $existing = $this->find($payload->identifier);
        if ($existing !== null) {
            throw new VulnerabilityExists($existing);
        }

        try {
            return $this->revisions->create(Vulnerability::class, $payload, $context, ['kind' => $payload->kind->value, 'identifier' => $payload->identifier]);
        } catch (UniqueConstraintViolationException) {
            throw new VulnerabilityExists($this->find($payload->identifier) ?? throw new LogicException('The identifier clashed but no Vulnerability has it.'));
        }
    }

    /**
     * Throws `StaleRevision` when `$basedOn` is no longer current.
     *
     * @throws ApiException 422 when the identifier or kind differs: that would be a different Vulnerability
     */
    public function revise(Vulnerability $vulnerability, VulnerabilityPayload $payload, string $basedOn, RevisionContext $context): Vulnerability
    {
        if ($payload->kind !== $vulnerability->kind || $payload->identifier !== $vulnerability->identifier) {
            throw new ApiException(422, 'vulnerability.identity_fixed', 'The kind and identifier of a Vulnerability cannot change: register a different one instead.', [
                'identifier' => ['Must stay '.$vulnerability->identifier.'.'],
            ]);
        }

        return $this->revisions->append($vulnerability, $payload, $basedOn, $context);
    }

    /**
     * The catalogue by reference, optionally one kind and a text matching an identifier or a title.
     *
     * @return Builder<Vulnerability>
     */
    public function listing(?VulnerabilityKind $kind, ?string $text): Builder
    {
        $query = Vulnerability::query()->select('vulnerabilities.*')->with('current.author')
            ->join('vulnerability_revisions as current_revision', 'current_revision.id', '=', 'vulnerabilities.current_revision_id');
        if ($kind !== null) {
            $query->where('vulnerabilities.kind', $kind->value);
        }
        if ($text !== null && $text !== '') {
            $like = '%'.addcslashes($text, '\\%_').'%';
            $query->where(fn (Builder $q) => $q->where('vulnerabilities.identifier', 'ilike', $like)->orWhereRaw("current_revision.payload->>'title' ilike ?", [$like]));
        }

        return $query->orderBy('vulnerabilities.reference_number');
    }

    /** The Vulnerability with that identifier (any case), or null. */
    public function find(string $identifier): ?Vulnerability
    {
        return Vulnerability::query()->whereRaw('lower(identifier) = ?', [mb_strtolower($identifier)])->first();
    }
}
