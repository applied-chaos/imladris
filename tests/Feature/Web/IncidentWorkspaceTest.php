<?php

declare(strict_types=1);

use App\Incidents\Role;
use App\Models\Principal;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Incidents;
use Tests\Support\Web;

it('renders the tree with the Incidents the caller may see', function (): void {
    $root = Incidents::create('Master');
    $child = Incidents::create('Child', $root);
    Incidents::create('Hidden');
    $priya = Incidents::holding(Role::Investigator, $root);

    Web::as($priya)->get('/incidents')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Incidents/Workspace')
        ->where('workspace.incidents.0.reference', $root->reference)
        ->where('workspace.incidents.1.reference', $child->reference)
        ->has('workspace.incidents', 2)
        ->where('workspace.selected', null)
        ->where('workspace.can_create_top_level', false));
});

it('selects an Incident with its grants and refuses a caller without a Role on it', function (): void {
    $root = Incidents::create('Master');
    $child = Incidents::create('Child', $root);
    $priya = Incidents::holding(Role::Investigator, $root);

    Web::as($priya)->get("/incidents/{$child->reference}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('workspace.selected.reference', $child->reference)
        ->where('workspace.grants.0.inherited', true));
    Web::as(Principal::factory()->create())->get("/incidents/{$child->reference}")->assertForbidden();
});
