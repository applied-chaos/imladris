<?php

declare(strict_types=1);

use Tests\Support\ObservationScene;

const EMAIL_OBS = '/api/incidents/INC-0001/observations';
const EMAIL_REL = '/api/incidents/INC-0001/relationships';

it('records an Email Address lower-cased and keyed by the address', function (): void {
    $s = ObservationScene::make();

    $s->analyst->post(EMAIL_OBS, ['kind' => 'email_address', 'value' => 'Alice.Smith@Example.COM', 'display_name' => 'Alice Smith'])
        ->assertCreated()->assertJsonPath('code', 'EA-001')->assertJsonPath('name', 'alice.smith@example.com')
        ->assertJsonPath('attributes.value', 'alice.smith@example.com')->assertJsonPath('attributes.display_name', 'Alice Smith');
    $s->analyst->post(EMAIL_OBS, ['kind' => 'email_address', 'value' => 'ALICE.SMITH@example.com'])->assertConflict();
});

it('refuses a bad or missing Email Address and an over-long one', function (string $value): void {
    $s = ObservationScene::make();

    $s->analyst->post(EMAIL_OBS, ['kind' => 'email_address', 'value' => $value])->assertUnprocessable()->assertJsonValidationErrors('value');
})->with(['not an address' => ['alice'], 'no domain' => ['alice@'], 'two ats' => ['a@b@c'], 'space' => ['a b@example.com'], 'empty' => [''], 'long' => [str_repeat('a', 250).'@example.com']]);

it('accepts an internationalised or unusual Email Address', function (string $value): void {
    $s = ObservationScene::make();

    $s->analyst->post(EMAIL_OBS, ['kind' => 'email_address', 'value' => $value])->assertCreated();
})->with(['idn' => ['jörg@bücher.example'], 'unusual local part' => ['a+b!c@example.com']]);

it('edits an Email Address and re-keys it', function (): void {
    $s = ObservationScene::make();
    $code = $s->record('email_address', ['value' => 'a@example.com']);

    $s->analyst->patch(EMAIL_OBS."/{$code}", ['version' => 1, 'value' => 'B@Example.com'])->assertOk()->assertJsonPath('attributes.value', 'b@example.com')->assertJsonPath('version', 2);
    $s->analyst->post(EMAIL_OBS, ['kind' => 'email_address', 'value' => 'b@example.com'])->assertConflict();
});

it('records an Email Message with typed references, normalised headers and a display name from the subject', function (): void {
    $s = ObservationScene::make();
    $from = $s->record('email_address', ['value' => 'a@evil.example']);
    $to1 = $s->record('email_address', ['value' => 'x@corp.example']);
    $to2 = $s->record('email_address', ['value' => 'y@corp.example']);
    $file = $s->record('file', ['name' => 'invoice.pdf.exe', 'sha256' => hash('sha256', 'a')]);

    $r = $s->analyst->post(EMAIL_OBS, [
        'kind' => 'email_message', 'from' => $from, 'sender' => $from, 'to' => [$to1, $to2], 'cc' => [$to2], 'attachments' => [$file],
        'message_id' => '<AbC123@Evil.Example>', 'subject' => 'Invoice overdue', 'date' => '2026-11-28T03:00:00+01:00',
        'received_lines' => ['from a by b', 'from c by d'],
    ])->assertCreated()->assertJsonPath('code', 'EM-001')->assertJsonPath('name', 'Invoice overdue');

    expect($r->json('attributes'))->toBe([
        'message_id' => 'abc123@evil.example', 'subject' => 'Invoice overdue', 'date' => '2026-11-28T02:00:00.000Z',
        'received_lines' => ['from a by b', 'from c by d'], 'from' => $from, 'sender' => $from, 'to' => [$to1, $to2], 'cc' => [$to2], 'bcc' => [], 'attachments' => [$file],
    ]);
});

it('keys an Email Message by message id, whatever its brackets or case', function (): void {
    $s = ObservationScene::make();

    $s->analyst->post(EMAIL_OBS, ['kind' => 'email_message', 'message_id' => '<One@x.example>', 'subject' => 'a'])->assertCreated()->assertJsonPath('name', 'a');
    $s->analyst->post(EMAIL_OBS, ['kind' => 'email_message', 'message_id' => 'one@X.example', 'subject' => 'b'])->assertConflict();
    $s->analyst->post(EMAIL_OBS, ['kind' => 'email_message', 'message_id' => '<two@x.example>'])->assertCreated()->assertJsonPath('name', 'two@x.example');
});

it('keys an Email Message without a message id by from, sorted recipients, date and subject', function (): void {
    $s = ObservationScene::make();
    $from = $s->record('email_address', ['value' => 'a@evil.example']);
    $x = $s->record('email_address', ['value' => 'x@corp.example']);
    $y = $s->record('email_address', ['value' => 'y@corp.example']);
    $base = ['kind' => 'email_message', 'from' => $from, 'to' => [$x, $y], 'date' => '2026-11-28T02:00:00Z', 'subject' => 's'];

    $s->analyst->post(EMAIL_OBS, $base)->assertCreated();
    $s->analyst->post(EMAIL_OBS, [...$base, 'to' => [$y, $x], 'date' => '2026-11-28T03:00:00+01:00'])->assertConflict();
    $s->analyst->post(EMAIL_OBS, [...$base, 'subject' => 'other'])->assertCreated();
    $s->analyst->post(EMAIL_OBS, [...$base, 'to' => [$x]])->assertCreated();
});

it('refuses an Email Message with neither from nor message id, and bad references', function (): void {
    $s = ObservationScene::make();
    $from = $s->record('email_address', ['value' => 'a@evil.example']);
    $host = $s->record('host', ['name' => 'fs-01']);
    $ok = ['kind' => 'email_message', 'from' => $from];

    $s->analyst->post(EMAIL_OBS, ['kind' => 'email_message', 'subject' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('from');
    $s->analyst->post(EMAIL_OBS, [...$ok, 'from' => $host])->assertUnprocessable()->assertJsonValidationErrors('from');
    $s->analyst->post(EMAIL_OBS, [...$ok, 'to' => [$from, $host]])->assertUnprocessable()->assertJsonValidationErrors('to.1');
    $s->analyst->post(EMAIL_OBS, [...$ok, 'cc' => ['EA-099']])->assertUnprocessable()->assertJsonValidationErrors('cc.0');
    $s->analyst->post(EMAIL_OBS, [...$ok, 'attachments' => [$from]])->assertUnprocessable()->assertJsonValidationErrors('attachments.0');
    $s->analyst->post(EMAIL_OBS, [...$ok, 'bcc' => [$from, $from]])->assertUnprocessable()->assertJsonValidationErrors('bcc.1');
    $s->analyst->post(EMAIL_OBS, [...$ok, 'date' => '2026-11-28T03:00:00'])->assertUnprocessable()->assertJsonValidationErrors('date');
});

it('edits recipients of an Email Message and bumps its version', function (): void {
    $s = ObservationScene::make();
    $from = $s->record('email_address', ['value' => 'a@evil.example']);
    $x = $s->record('email_address', ['value' => 'x@corp.example']);
    $msg = $s->record('email_message', ['from' => $from, 'message_id' => 'm1@x']);

    $s->analyst->patch(EMAIL_OBS."/{$msg}", ['version' => 1, 'to' => [$x]])->assertOk()->assertJsonPath('attributes.to', [$x])->assertJsonPath('version', 2);
});

it('allows the Email Address relationships of ADR 0029 and refuses others', function (): void {
    $s = ObservationScene::make();
    $addr = $s->record('email_address', ['value' => 'a@evil.example']);
    $account = $s->record('user_account', ['account_type' => 'windows-domain', 'login' => 'CORP\a']);
    $person = $s->record('identity', ['name' => 'Alice', 'identity_class' => 'individual']);
    $actor = $s->record('threat_actor', ['name' => 'APT-X']);
    $host = $s->record('host', ['name' => 'fs-01']);
    $file = $s->record('file', ['name' => 'x.exe', 'sha256' => hash('sha256', 'a')]);
    $msg = $s->record('email_message', ['message_id' => 'm1@x']);
    $rel = static fn (string $type, string $source, string $target) => $s->analyst->post(EMAIL_REL, ['type' => $type, 'source' => $source, 'target' => $target]);

    $rel('owns', $person, $addr)->assertCreated();
    $rel('belongs-to', $addr, $account)->assertCreated();
    $rel('uses', $actor, $addr)->assertCreated();
    $rel('impersonates', $addr, $person)->assertCreated();
    $rel('delivers', $msg, $file)->assertCreated();
    $rel('owns', $account, $addr)->assertUnprocessable();
    $rel('belongs-to', $addr, $host)->assertUnprocessable();
    $rel('delivers', $addr, $file)->assertUnprocessable();
});
