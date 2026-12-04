<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Evidence\Evidence;
use App\Evidence\EvidenceStatus;
use App\Evidence\EvidenceType;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use App\Observations\Observation;
use App\Observations\Relationship;
use App\Records\ReviewState;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** INC-0001 with a Lead, an Analyst, a Viewer, an outsider and an Agent bound to the Incident. */
final readonly class ObservationScene
{
    public function __construct(
        public Api $lead,
        public Api $analyst,
        public Api $viewer,
        public Api $outsider,
        public Api $agent,
    ) {}

    public static function make(): self
    {
        config(['broadcasting.default' => 'null']);
        $lead = Api::as(Principal::factory()->create(['username' => 'lead']));
        $analyst = Api::as(Principal::factory()->create(['username' => 'analyst']));
        $viewer = Api::as(Principal::factory()->create(['username' => 'viewer']));
        $outsider = Api::as(Principal::factory()->create(['username' => 'outsider']));
        $lead->post('/api/incidents', ['title' => 'Finance intrusion', 'members' => [
            ['username' => 'analyst', 'role' => Role::Analyst->value],
            ['username' => 'viewer', 'role' => Role::Viewer->value],
        ]])->assertCreated();
        $issued = $lead->post('/api/incidents/INC-0001/agent-tokens', [
            'agent' => 'agent:triage-bot',
            'expires_at' => Date::now()->addDay()->toIso8601String(),
        ])->assertCreated()->json('token');
        assert(is_string($issued));

        return new self($lead, $analyst, $viewer, $outsider, Api::bearer($issued));
    }

    /**
     * Records an Observation as the Analyst and returns its code.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function record(string $kind, array $attributes, ?Api $as = null): string
    {
        $code = ($as ?? $this->analyst)->post('/api/incidents/INC-0001/observations', ['kind' => $kind, ...$attributes])
            ->assertCreated()->json('code');
        assert(is_string($code));

        return $code;
    }

    /** @return TestResponse<Response> */
    public function get(string $path, ?Api $as = null): TestResponse
    {
        return ($as ?? $this->viewer)->get("/api/incidents/INC-0001/{$path}");
    }

    public static function evidence(string $code = 'EV-001', EvidenceStatus $status = EvidenceStatus::Registered): Evidence
    {
        $incident = Incident::query()->where('code', 'INC-0001')->firstOrFail();
        $author = Principal::query()->where('username', 'analyst')->firstOrFail();

        return Evidence::query()->create([
            'incident_id' => $incident->id,
            'code' => $code,
            'title' => "Log {$code}",
            'type' => EvidenceType::LogExtract,
            'description' => '',
            'filename' => 'vpn.log',
            'sha256' => hash('sha256', $code),
            'size_bytes' => 10,
            'status' => $status,
            'storage_key' => "evidence/{$code}",
            'source_system' => 'fw-edge-02',
            'collection_method' => 'Exported',
            'collected_at' => Date::now(),
            'collected_by' => $author->id,
            'author_id' => $author->id,
        ]);
    }

    /** Draws a Relationship the way the Relationships ticket's API will, as the Analyst. */
    /** @return array{version: int, into_version: int} the stored versions a Merge request must send */
    public static function mergeVersions(string $absorbed, string $survivor): array
    {
        return [
            'version' => self::versionOf($absorbed),
            'into_version' => self::versionOf($survivor),
        ];
    }

    /** 1 for a code nobody holds, so a request about a missing Observation still passes validation. */
    private static function versionOf(string $code): int
    {
        $version = Observation::query()->where('code', $code)->value('version');

        return is_int($version) ? $version : 1;
    }

    public static function relate(string $source, string $target, string $type = 'related-to', ReviewState $state = ReviewState::Accepted): Relationship
    {
        $incident = Incident::query()->where('code', 'INC-0001')->firstOrFail();
        $author = Principal::query()->where('username', 'analyst')->firstOrFail();
        $ends = Observation::query()->whereIn('code', [$source, $target])->pluck('id', 'code');

        return Relationship::query()->create([
            'incident_id' => $incident->id,
            'code' => sprintf('RL-%03d', Relationship::withTrashed()->count() + 1),
            'type' => $type,
            'source_id' => $ends[$source],
            'target_id' => $ends[$target],
            'review_state' => $state,
            'author_id' => $author->id,
        ]);
    }
}
