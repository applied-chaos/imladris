<?php

declare(strict_types=1);

use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Support\Facades\DB;
use Tests\Support\Acted;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Investigated;
use Tests\Support\Json;

/** @return array{string, Incident, Principal, string} the Investigation path, its Incident, the Investigator and the linked Assertion's reference */
function linkedInvestigation(): array
{
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $file = Acted::server('FILE-01', $investigator);
    $created = Api::as($investigator)->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $base = Investigated::of($incident, $created);
    $assertion = Json::string(Api::as($investigator)->post(Asserted::path($incident), Asserted::body($file, ['links' => [Asserted::supports(Asserted::observation($incident, $investigator))]]))->assertCreated(), 'reference');
    Api::as($investigator)->post("{$base}/links", ['kind' => 'assertion', 'assertion' => $assertion])->assertCreated();

    return [$base, $incident, $investigator, $assertion];
}

it('unlinks an Assertion: the Briefing stops listing it and the link stays in the audit trail', function (): void {
    [$base, , $investigator, $assertion] = linkedInvestigation();

    Api::as($investigator)->delete("{$base}/links?kind=assertion&assertion={$assertion}")->assertNoContent();

    expect(Json::rows(Api::as($investigator)->get("{$base}/briefing")->assertOk(), 'assertions'))->toBe([])
        ->and(DB::table('audit_log')->where('entity_type', 'investigation_links')->orderBy('sequence')->pluck('action')->all())->toBe(['created', 'updated']);
});

it('answers 204 again when the target is not linked, and lets it be linked afresh', function (): void {
    [$base, , $investigator, $assertion] = linkedInvestigation();
    $unlink = "{$base}/links?kind=assertion&assertion={$assertion}";

    Api::as($investigator)->delete($unlink)->assertNoContent();
    Api::as($investigator)->delete($unlink)->assertNoContent();
    Api::as($investigator)->post("{$base}/links", ['kind' => 'assertion', 'assertion' => $assertion])->assertCreated();

    expect(Json::column(Api::as($investigator)->get("{$base}/briefing")->assertOk(), 'reference', 'assertions'))->toBe([$assertion]);
});

it('links and unlinks an Agent Run by its reference, and refuses an unknown target', function (): void {
    [$base, $incident, $investigator] = linkedInvestigation();
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Agent);
    $run = Agents::openRun($agent);

    Api::as($investigator)->post("{$base}/links", ['kind' => 'agent_run', 'agent_run' => $run->reference])->assertCreated();
    expect(Json::column(Api::as($investigator)->get("{$base}/briefing")->assertOk(), 'id', 'runs'))->toBe([$run->id]);

    Api::as($investigator)->delete("{$base}/links?kind=agent_run&agent_run={$run->reference}")->assertNoContent();
    expect(Json::rows(Api::as($investigator)->get("{$base}/briefing")->assertOk(), 'runs'))->toBe([]);
    Api::as($investigator)->delete("{$base}/links?kind=assertion&assertion=AST-99999")->assertUnprocessable();
});

it('keeps unlink to those who may manage the Investigation', function (): void {
    [$base, $incident, , $assertion] = linkedInvestigation();

    Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident))->delete("{$base}/links?kind=assertion&assertion={$assertion}")->assertForbidden();
});
