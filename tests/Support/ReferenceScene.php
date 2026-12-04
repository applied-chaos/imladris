<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Incidents\Role;
use App\Models\Principal;

/** People who differ only in what they may do to Reference Data. */
final readonly class ReferenceScene
{
    public function __construct(
        public Api $admin,
        public Api $lead,
        public Api $analyst,
        public Api $viewer,
        public Api $outsider,
    ) {}

    public static function make(): self
    {
        $lead = Api::as(Principal::factory()->create(['username' => 'lead']));
        $analyst = Api::as(Principal::factory()->create(['username' => 'analyst']));
        $viewer = Api::as(Principal::factory()->create(['username' => 'viewer']));
        $lead->post('/api/incidents', ['title' => 'Finance intrusion', 'members' => [
            ['username' => 'analyst', 'role' => Role::Analyst->value],
            ['username' => 'viewer', 'role' => Role::Viewer->value],
        ]])->assertCreated();

        return new self(
            Api::as(Principal::factory()->admin()->create(['username' => 'root'])),
            $lead,
            $analyst,
            $viewer,
            Api::as(Principal::factory()->create(['username' => 'outsider'])),
        );
    }
}
