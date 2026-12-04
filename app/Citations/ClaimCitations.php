<?php

declare(strict_types=1);

namespace App\Citations;

use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\StaleRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Citing and unciting for claims that own their Citations: Relationships, Verdicts and Reference Links. */
final class ClaimCitations
{
    public function __construct(private readonly Citations $citations) {}

    /**
     * Adds a claim's initial Citations, reporting errors under `citations.N.evidence`.
     *
     * @param  list<NewCitation>  $new
     *
     * @throws ValidationException
     */
    public function addAll(Incident $incident, ClaimType $type, string $claimId, array $new, Principal $author): void
    {
        if ($type->needsSupport() && ! array_filter($new, static fn (NewCitation $c): bool => $c->stance === Stance::Supports)) {
            throw ValidationException::withMessages(['citations' => ['At least one Citation must support the claim.']]);
        }
        foreach ($new as $index => $citation) {
            $this->citations->add($incident, $type, $claimId, $citation, $author, "citations.{$index}.evidence");
        }
    }

    /**
     * @throws StaleRecord
     * @throws ConflictHttpException
     * @throws NotFoundHttpException
     */
    public function withdraw(ClaimType $type, string $claimId, string $citationId, int $version, Principal $author): void
    {
        DB::transaction(function () use ($type, $claimId, $citationId, $version, $author): void {
            $citation = Citation::query()->on($type, $claimId)->whereKey($citationId)->first() ?? throw new NotFoundHttpException('Citation not found');
            if ($type->needsSupport() && $citation->stance === Stance::Supports
                && ! Citation::query()->on($type, $claimId)->where('stance', Stance::Supports)->whereKeyNot($citationId)->exists()) {
                throw new ConflictHttpException('A Verdict needs a supporting Citation; withdraw the Verdict instead.');
            }
            $citation->tombstone($version, $author);
        });
    }

    /** Withdraws every live Citation of a claim that is itself being withdrawn. */
    public function withdrawAll(ClaimType $type, string $claimId, Principal $author): void
    {
        foreach (Citation::query()->on($type, $claimId)->get() as $citation) {
            $citation->tombstone($citation->version, $author);
        }
    }
}
