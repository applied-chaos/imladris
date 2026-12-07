<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;
use Tests\Support\ActionScene;
use Tests\Support\IndicatorScene;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

it('counts live Indicators and Actions beside their section links', function (): void {
    $s = ObservationScene::make();
    IndicatorScene::indicator($s);
    IndicatorScene::indicator($s, ['pattern' => "[ipv4-addr:value = '198.51.100.7']"]);
    $gone = ActionScene::action($s);
    ActionScene::action($s, ['name' => 'Reset the service account']);
    $s->analyst->delete(ActionScene::BASE."/{$gone}?version=1")->assertNoContent();

    Web::asNamed('viewer')->get('/incidents/INC-0001')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('incident.counts.indicators', 2)
        ->where('incident.counts.actions', 1));
});
