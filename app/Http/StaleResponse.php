<?php

declare(strict_types=1);

namespace App\Http;

use App\Actions\Action;
use App\Actions\ActionPresenter;
use App\Assertions\Assertion;
use App\Assertions\AssertionPresenter;
use App\Auth\Allowlist\AllowlistEntry;
use App\Data\ClockSkewCorrectionData;
use App\Data\EntityData;
use App\Data\OpenQuestionData;
use App\Data\RoleGrantData;
use App\Data\StaleAction;
use App\Data\StaleAllowlistEntry;
use App\Data\StaleAssertion;
use App\Data\StaleClockSkewCorrection;
use App\Data\StaleEntity;
use App\Data\StaleInvestigation;
use App\Data\StaleOpenQuestion;
use App\Data\StaleRoleGrant;
use App\Data\StaleVulnerability;
use App\Data\VulnerabilityData;
use App\Entities\Entity;
use App\Http\Controllers\AllowlistController;
use App\Incidents\RoleGrant;
use App\Investigations\Investigation;
use App\Investigations\InvestigationPresenter;
use App\Investigations\OpenQuestion;
use App\Models\Principal;
use App\Observations\ClockSkew\ClockSkewCorrection;
use App\Records\StaleRecord;
use App\Revisions\StaleRevision;
use App\Vulnerabilities\Vulnerability;
use Illuminate\Http\JsonResponse;

/** The one place a `StaleRecord` becomes its 409 response: `{message, current}` with the stored record in the route's shape. */
final class StaleResponse
{
    public function __invoke(StaleRecord $stale): ?JsonResponse
    {
        $current = $stale->current;

        return match (true) {
            $current instanceof AllowlistEntry => response()->json(new StaleAllowlistEntry($stale->getMessage(), AllowlistController::entry($current)), 409),
            $current instanceof RoleGrant => response()->json(new StaleRoleGrant($stale->getMessage(), RoleGrantData::fromGrant($current->load(['incident', 'principal', 'author']))), 409),
            $current instanceof ClockSkewCorrection => response()->json(new StaleClockSkewCorrection($stale->getMessage(), ClockSkewCorrectionData::fromCorrection($current->load(ClockSkewCorrection::RELATIONS))), 409),
            $current instanceof OpenQuestion => response()->json(new StaleOpenQuestion($stale->getMessage(), OpenQuestionData::fromQuestion($current->load('raisedBy'))), 409),
            default => null,
        };
    }

    /** A write based on a Revision that is no longer current: one arm per revisable type, each with its own `Stale<Type>` body. */
    public function revision(StaleRevision $stale): ?JsonResponse
    {
        $current = $stale->current;

        return match (true) {
            $current instanceof Entity => response()->json(new StaleEntity($stale->getMessage(), EntityData::fromEntity($current->load('current.author'))), 409),
            $current instanceof Assertion => response()->json(new StaleAssertion($stale->getMessage(), AssertionPresenter::for(self::viewer())->assertions([$current->load('incident')])[0]), 409),
            $current instanceof Action => response()->json(new StaleAction($stale->getMessage(), ActionPresenter::for(self::viewer())->current([$current])[0]), 409),
            $current instanceof Investigation => response()->json(new StaleInvestigation($stale->getMessage(), InvestigationPresenter::for(self::viewer())->current([$current])[0]), 409),
            $current instanceof Vulnerability => response()->json(new StaleVulnerability($stale->getMessage(), VulnerabilityData::fromVulnerability($current->load('current.author'))), 409),
            default => null,
        };
    }

    private static function viewer(): Principal
    {
        $viewer = request()->user();
        assert($viewer instanceof Principal);

        return $viewer;
    }
}
