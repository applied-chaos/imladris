<?php

declare(strict_types=1);

use App\Evidence\EvidenceItem;
use App\Incidents\Incident;
use App\Incidents\Role;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Evidence;
use Tests\Support\FakeObjectStore;
use Tests\Support\Incidents;
use Tests\Support\Web;

function explorerStore(): FakeObjectStore
{
    config(['evidence.part_size' => 10]);
    Queue::fake();

    return FakeObjectStore::install();
}

function storedItem(Incident $incident, FakeObjectStore $store, string $bytes, string $path = '/var/log/auth.log'): EvidenceItem
{
    return Evidence::verify(Evidence::upload(Api::as(Incidents::holding(Role::Investigator, $incident)), $store, $incident, $bytes, ['original_path' => $path]));
}

it('lists an Incident\'s Evidence Items with their integrity fields for a reader', function (): void {
    $store = explorerStore();
    $incident = Incidents::create();
    $first = storedItem($incident, $store, 'same bytes', '/a');
    $second = storedItem($incident, $store, 'same bytes', '/b');
    $reviewer = Incidents::holding(Role::Reviewer, $incident);

    Web::as($reviewer)->get("/incidents/{$incident->reference}/evidence")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Evidence/Index')
        ->where('evidence.incident.reference', $incident->reference)
        ->where('evidence.truncated', false)
        ->has('evidence.items', 2)
        ->where('evidence.items.0.reference', $first->reference)
        ->where('evidence.items.0.state', 'stored')
        ->where('evidence.items.0.stored_sha256', hash('sha256', 'same bytes'))
        ->where('evidence.items.1.original_path', '/b')
        ->where('evidence.items.1.shared_with', [$first->reference]));
    expect($second->reference)->not->toBe($first->reference);
});

it('shows one Item with provenance, and a failed one with both digests', function (): void {
    $store = explorerStore();
    $incident = Incidents::create();
    $bad = Evidence::verify(Evidence::upload(Api::as(Incidents::holding(Role::Investigator, $incident)), $store, $incident, 'actual', ['sha256' => hash('sha256', 'claimed')]));
    $reader = Incidents::holding(Role::Reviewer, $incident);

    Web::as($reader)->get("/incidents/{$incident->reference}/evidence/{$bad->reference}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Evidence/Show')
        ->where('detail.item.state', 'failed')
        ->where('detail.item.claimed_sha256', hash('sha256', 'claimed'))
        ->where('detail.item.found_sha256', hash('sha256', 'actual'))
        ->where('detail.item.stored_sha256', null)
        ->where('detail.item.collector', 'priya')
        ->where('detail.incident.reference', $incident->reference));
});

it('shows a Read-only stakeholder derived Items only, and 404s an Item of another Incident', function (): void {
    $store = explorerStore();
    $incident = Incidents::create();
    $other = Incidents::create();
    $item = storedItem($incident, $store, 'x');
    $stakeholder = Incidents::holding(Role::ReadOnlyStakeholder, $incident);
    $elsewhere = Incidents::holding(Role::Reviewer, $other);

    Web::as($stakeholder)->get("/incidents/{$incident->reference}/evidence")->assertInertia(fn (AssertableInertia $page) => $page->has('evidence.items', 0));
    Web::as($stakeholder)->get("/incidents/{$incident->reference}/evidence/{$item->reference}")->assertNotFound();
    Web::as($elsewhere)->get("/incidents/{$other->reference}/evidence/{$item->reference}")->assertNotFound();
    Web::as($elsewhere)->get("/incidents/{$incident->reference}/evidence")->assertForbidden();
});
