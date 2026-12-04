<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Citations\Citation;
use App\Data\StaleCitation;
use App\Http\Requests\CiteRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Records\Record;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

/** Citation routes for a claim controller, which supplies `claimType()`, `claim()` and the injected `$citations`, `$claimCitations` and `$presenter`. */
trait CitesClaims
{
    /**
     * Cite registered Evidence for this claim. Pending or failed Evidence is refused.
     */
    #[Response(201, 'The Citation', type: 'CitationData')]
    public function cite(CiteRequest $request, string $code, string $claim): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $record = $this->claim($access->incident, $claim);
        $this->beforeCite($record);
        $citation = $this->citations->add($access->incident, $this->claimType(), $record->id, $request->citation(), $principal);

        return response()->json($this->presenter->citation($citation, $principal), 201);
    }

    /**
     * Withdraw a Citation added in error; it stays in the history. Send the Citation's `version`.
     */
    #[Response(204, 'Withdrawn')]
    #[Response(409, 'Stale version, or the last supporting Citation of a Verdict; a stale body carries the current Citation', type: StaleCitation::class)]
    public function uncite(VersionRequest $request, string $code, string $claim, string $citation): \Illuminate\Http\Response|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $record = $this->claim($access->incident, $claim);

        $this->claimCitations->withdraw($this->claimType(), $record->id, $citation, $request->integer('version'), $principal);

        return response()->noContent();
    }

    /** A claim controller overrides this to refuse a Citation on a claim that cannot take one. */
    protected function beforeCite(Record $claim): void {}
}
