<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const OBSERVATIONS = '/api/incidents/INC-0001/observations';

it('canonicalises the User Account properties and keeps the natural key', function (): void {
    $s = ObservationScene::make();

    $s->analyst->post(OBSERVATIONS, [
        'kind' => 'user_account', 'account_type' => 'windows-domain', 'login' => 'CORP\svc_backup', 'user_id' => 's-1-5-21-1-2-3-1105',
        'display_name' => 'Backup service', 'is_privileged' => true, 'is_service_account' => '1',
        'account_created' => '2026-01-02T03:04:05+01:00', 'account_last_login' => '2026-11-28T02:00:00.123Z',
    ])->assertCreated()
        ->assertJsonPath('attributes.user_id', 'S-1-5-21-1-2-3-1105')
        ->assertJsonPath('attributes.display_name', 'Backup service')
        ->assertJsonPath('attributes.is_privileged', true)
        ->assertJsonPath('attributes.is_service_account', true)
        ->assertJsonPath('attributes.account_created', '2026-01-02T02:04:05.000Z')
        ->assertJsonPath('attributes.account_last_login', '2026-11-28T02:00:00.123Z');
    $s->analyst->post(OBSERVATIONS, ['kind' => 'user_account', 'account_type' => 'unix', 'login' => 'root', 'user_id' => '0'])
        ->assertCreated()->assertJsonPath('attributes.user_id', '0');

    $s->analyst->post(OBSERVATIONS, ['kind' => 'user_account', 'account_type' => 'windows-domain', 'login' => 'corp\SVC_BACKUP', 'user_id' => 'S-1-5-21-9'])
        ->assertConflict();
    $s->analyst->post(OBSERVATIONS, ['kind' => 'user_account', 'account_type' => 'unix', 'login' => 'x', 'account_created' => '2026-01-02T03:04:05'])
        ->assertUnprocessable()->assertJsonValidationErrors('account_created');
});

it('accepts File times only on a File that names its Host', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $sha = str_repeat('a', 64);

    $s->analyst->post(OBSERVATIONS, ['kind' => 'file', 'sha256' => $sha, 'mtime' => '2026-11-28T02:00:00Z'])
        ->assertUnprocessable()->assertJsonValidationErrors('mtime');
    $s->analyst->post(OBSERVATIONS, [
        'kind' => 'file', 'sha256' => $sha, 'host' => $host, 'name' => 'evil.exe', 'ctime' => '2026-11-28T01:00:00Z', 'mtime' => '2026-11-28T02:00:00Z',
        'atime' => '2026-11-28T03:00:00Z', 'mime_type' => 'application/vnd.microsoft.portable-executable', 'imphash' => strtoupper(str_repeat('b', 32)),
        'compile_time' => '2026-05-01T00:00:00Z', 'signer' => 'Contoso Ltd',
    ])->assertCreated()
        ->assertJsonPath('attributes.ctime', '2026-11-28T01:00:00.000Z')
        ->assertJsonPath('attributes.imphash', str_repeat('b', 32))
        ->assertJsonPath('attributes.signer', 'Contoso Ltd')
        ->assertJsonPath('attributes.compile_time', '2026-05-01T00:00:00.000Z');
    $s->analyst->post(OBSERVATIONS, ['kind' => 'file', 'sha256' => str_repeat('c', 64), 'compile_time' => '2026-05-01T00:00:00Z', 'imphash' => str_repeat('d', 32)])
        ->assertCreated();
});

it('stores Host MAC addresses in lower-case colon form', function (): void {
    $s = ObservationScene::make();

    $s->analyst->post(OBSERVATIONS, ['kind' => 'host', 'name' => 'fs-01', 'mac_addresses' => ['AA-BB-CC-DD-EE-FF', 'aabb.ccdd.ee00', '00:11:22:33:44:55', 'aa:bb:cc:dd:ee:ff']])
        ->assertCreated()->assertJsonPath('attributes.mac_addresses', ['aa:bb:cc:dd:ee:ff', 'aa:bb:cc:dd:ee:00', '00:11:22:33:44:55']);
    $s->analyst->post(OBSERVATIONS, ['kind' => 'host', 'name' => 'fs-02', 'mac_addresses' => ['nope']])
        ->assertUnprocessable();
});

it('records Mutexes keyed by Host and case-sensitive name', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);

    $s->analyst->post(OBSERVATIONS, ['kind' => 'mutex', 'name' => 'Global\MsWinZonesCacheCounterMutexA'])
        ->assertCreated()->assertJsonPath('code', 'MX-001')->assertJsonPath('name', 'Global\MsWinZonesCacheCounterMutexA');
    $s->analyst->post(OBSERVATIONS, ['kind' => 'mutex', 'name' => 'global\mswinzonescachecountermutexa'])->assertCreated()->assertJsonPath('code', 'MX-002');
    $s->analyst->post(OBSERVATIONS, ['kind' => 'mutex', 'name' => 'Global\MsWinZonesCacheCounterMutexA'])->assertConflict();
    $s->analyst->post(OBSERVATIONS, ['kind' => 'mutex', 'name' => 'Global\MsWinZonesCacheCounterMutexA', 'host' => $host])
        ->assertCreated()->assertJsonPath('attributes.host', $host);
    $s->analyst->post(OBSERVATIONS, ['kind' => 'mutex', 'name' => 'Global\MsWinZonesCacheCounterMutexA', 'host' => $host])->assertConflict();
    $s->analyst->post(OBSERVATIONS, ['kind' => 'mutex'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $s->analyst->post(OBSERVATIONS, ['kind' => 'mutex', 'name' => 'm', 'host' => 'IP-001'])->assertUnprocessable();
});

it('records X.509 Certificates keyed by SHA-256 fingerprint', function (): void {
    $s = ObservationScene::make();
    $fingerprint = strtoupper(hash('sha256', 'cert'));

    $s->analyst->post(OBSERVATIONS, [
        'kind' => 'x509_certificate', 'sha256' => $fingerprint, 'sha1' => str_repeat('A', 40), 'serial_number' => '04:00:aa', 'subject' => 'CN=evil.example',
        'issuer' => 'CN=Fake CA', 'not_before' => '2026-01-01T00:00:00Z', 'not_after' => '2027-01-01T00:00:00Z', 'subject_alternative_names' => ['evil.example', 'www.evil.example'],
    ])->assertCreated()
        ->assertJsonPath('code', 'XC-001')->assertJsonPath('name', 'CN=evil.example')
        ->assertJsonPath('attributes.sha256', strtolower($fingerprint))
        ->assertJsonPath('attributes.sha1', str_repeat('a', 40))
        ->assertJsonPath('attributes.subject_alternative_names', ['evil.example', 'www.evil.example'])
        ->assertJsonPath('attributes.not_after', '2027-01-01T00:00:00.000Z');
    $s->analyst->post(OBSERVATIONS, ['kind' => 'x509_certificate', 'sha256' => hash('sha256', 'cert')])->assertConflict();
    $s->analyst->post(OBSERVATIONS, ['kind' => 'x509_certificate', 'subject' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('sha256');
    $s->analyst->post(OBSERVATIONS, ['kind' => 'x509_certificate', 'sha256' => hash('sha256', 'o'), 'not_before' => '2027-01-01T00:00:00Z', 'not_after' => '2026-01-01T00:00:00Z'])
        ->assertUnprocessable()->assertJsonValidationErrors('not_after');
});

it('canonicalises registry hive aliases and slashes in a Registry Key', function (string $given, string $stored): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'ws-07']);

    $s->analyst->post(OBSERVATIONS, ['kind' => 'registry_key', 'host' => $host, 'key' => $given])
        ->assertCreated()->assertJsonPath('code', 'RK-001')->assertJsonPath('attributes.key', $stored)->assertJsonPath('name', $stored);
})->with([
    'HKLM' => ['HKLM\Software\Run', 'HKEY_LOCAL_MACHINE\Software\Run'],
    'kernel machine' => ['\REGISTRY\MACHINE\SOFTWARE\Run', 'HKEY_LOCAL_MACHINE\SOFTWARE\Run'],
    'HKCU' => ['hkcu\Software\Run', 'HKEY_CURRENT_USER\Software\Run'],
    'HKU' => ['HKU\S-1-5-18\Run', 'HKEY_USERS\S-1-5-18\Run'],
    'kernel user' => ['\Registry\User\S-1-5-18\Run', 'HKEY_USERS\S-1-5-18\Run'],
    'HKCR' => ['HKCR\.exe', 'HKEY_CLASSES_ROOT\.exe'],
    'HKCC' => ['HKCC\Software', 'HKEY_CURRENT_CONFIG\Software'],
    'full name any case' => ['hkey_local_machine\Software', 'HKEY_LOCAL_MACHINE\Software'],
    'slashes' => ['HKLM\\\\Software\\\\Run\\', 'HKEY_LOCAL_MACHINE\Software\Run'],
]);

it('keys a Registry Key by Host, case-insensitive key and value name', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'ws-07']);
    $other = $s->record('host', ['name' => 'ws-08']);
    $run = 'HKEY_LOCAL_MACHINE\Software\Microsoft\Windows\CurrentVersion\Run';

    $s->analyst->post(OBSERVATIONS, [
        'kind' => 'registry_key', 'host' => $host, 'key' => $run, 'value_name' => 'Updater', 'value_data' => 'c:\evil.exe', 'data_type' => 'REG_SZ',
        'modified_time' => '2026-11-28T03:00:00+01:00',
    ])->assertCreated()
        ->assertJsonPath('name', $run.'\Updater')
        ->assertJsonPath('attributes.host', $host)
        ->assertJsonPath('attributes.value_name', 'Updater')
        ->assertJsonPath('attributes.value_data', 'c:\evil.exe')
        ->assertJsonPath('attributes.data_type', 'REG_SZ')
        ->assertJsonPath('attributes.modified_time', '2026-11-28T02:00:00.000Z');
    $s->analyst->post(OBSERVATIONS, ['kind' => 'registry_key', 'host' => $host, 'key' => strtolower('HKLM\SOFTWARE\MICROSOFT\WINDOWS\CURRENTVERSION\RUN'), 'value_name' => 'updater'])
        ->assertConflict();
    $s->analyst->post(OBSERVATIONS, ['kind' => 'registry_key', 'host' => $host, 'key' => $run, 'value_name' => 'Other'])->assertCreated();
    $s->analyst->post(OBSERVATIONS, ['kind' => 'registry_key', 'host' => $host, 'key' => $run])->assertCreated()->assertJsonPath('attributes.value_name', '');
    $s->analyst->post(OBSERVATIONS, ['kind' => 'registry_key', 'host' => $host, 'key' => $run, 'value_name' => ''])->assertConflict();
    $s->analyst->post(OBSERVATIONS, ['kind' => 'registry_key', 'host' => $other, 'key' => $run, 'value_name' => 'Updater'])->assertCreated();
});

it('refuses a Registry Key without a Host, a hive, or with a bad data type or time', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'ws-07']);
    $ok = ['kind' => 'registry_key', 'host' => $host, 'key' => 'HKLM\Software'];

    $s->analyst->post(OBSERVATIONS, ['kind' => 'registry_key', 'key' => 'HKLM\Software'])->assertUnprocessable()->assertJsonValidationErrors('host');
    $s->analyst->post(OBSERVATIONS, [...$ok, 'host' => 'IP-001'])->assertUnprocessable();
    $s->analyst->post(OBSERVATIONS, [...$ok, 'key' => 'Software\Run'])->assertUnprocessable()->assertJsonValidationErrors('key');
    $s->analyst->post(OBSERVATIONS, [...$ok, 'key' => 'MACHINE\Run'])->assertUnprocessable()->assertJsonValidationErrors('key');
    $s->analyst->post(OBSERVATIONS, [...$ok, 'data_type' => 'REG_NOPE'])->assertUnprocessable()->assertJsonValidationErrors('data_type');
    $s->analyst->post(OBSERVATIONS, [...$ok, 'modified_time' => '2026-11-28T03:00:00'])->assertUnprocessable()->assertJsonValidationErrors('modified_time');
    $s->analyst->post(OBSERVATIONS, ['kind' => 'registry_key', 'host' => $host])->assertUnprocessable()->assertJsonValidationErrors('key');
});

it('edits a Registry Key and re-canonicalises its key', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'ws-07']);
    $code = $s->record('registry_key', ['host' => $host, 'key' => 'HKCU\Software\A', 'value_name' => 'v']);

    $s->analyst->patch(OBSERVATIONS."/{$code}", ['version' => 1, 'key' => 'HKU\S-1\B', 'data_type' => 'REG_DWORD', 'value_data' => '1'])
        ->assertOk()->assertJsonPath('attributes.key', 'HKEY_USERS\S-1\B')->assertJsonPath('attributes.data_type', 'REG_DWORD')->assertJsonPath('version', 2);
});

it('canonicalises a URL: scheme and host lower-cased, default port and fragment dropped, path and query kept', function (string $given, string $stored): void {
    $s = ObservationScene::make();

    $s->analyst->post(OBSERVATIONS, ['kind' => 'url', 'value' => $given])
        ->assertCreated()->assertJsonPath('code', 'UR-001')->assertJsonPath('attributes.value', $stored)->assertJsonPath('name', $stored);
})->with([
    'case and fragment' => ['HTTP://Example.COM/A/b?Q=1#frag', 'http://example.com/A/b?Q=1'],
    'default https port' => ['https://example.com:443/x', 'https://example.com/x'],
    'default http port' => ['http://example.com:80', 'http://example.com'],
    'other port kept' => ['http://example.com:8080/x', 'http://example.com:8080/x'],
    'https on 80 kept' => ['https://example.com:80/', 'https://example.com:80/'],
    'trailing dot' => ['https://Example.com./p', 'https://example.com/p'],
    'ipv6' => ['http://[2001:DB8::1]:80/p', 'http://[2001:db8::1]/p'],
    'userinfo kept' => ['ftp://User:Pw@Files.Example.com:21/a', 'ftp://User:Pw@files.example.com/a'],
    'path case kept' => ['https://example.com/Path%2Fcase', 'https://example.com/Path%2Fcase'],
]);

it('keys a URL by its canonical value and refuses what is not an absolute URL', function (): void {
    $s = ObservationScene::make();

    $s->analyst->post(OBSERVATIONS, ['kind' => 'url', 'value' => 'https://evil.example/a?x=1'])->assertCreated();
    $s->analyst->post(OBSERVATIONS, ['kind' => 'url', 'value' => 'HTTPS://EVIL.example:443/a?x=1#top'])->assertConflict();
    $s->analyst->post(OBSERVATIONS, ['kind' => 'url', 'value' => 'https://evil.example/A?x=1'])->assertCreated();
    foreach (['evil.example/a', 'http://', '/relative', 'http://a b/', 'http://evil.example:99999/'] as $bad) {
        $s->analyst->post(OBSERVATIONS, ['kind' => 'url', 'value' => $bad])->assertUnprocessable()->assertJsonValidationErrors('value');
    }
    $s->analyst->post(OBSERVATIONS, ['kind' => 'url'])->assertUnprocessable()->assertJsonValidationErrors('value');
});

it('takes infrastructure types on a URL and edits it with re-canonicalisation', function (): void {
    $s = ObservationScene::make();
    $code = $s->record('url', ['value' => 'https://evil.example/a', 'infrastructure_types' => ['phishing', 'phishing']]);

    $s->analyst->get(OBSERVATIONS."/{$code}")->assertOk()->assertJsonPath('attributes.infrastructure_types', ['phishing']);
    $s->analyst->patch(OBSERVATIONS."/{$code}", ['version' => 1, 'value' => 'HTTPS://Evil.example:443/b#x'])
        ->assertOk()->assertJsonPath('attributes.value', 'https://evil.example/b')->assertJsonPath('version', 2);
});

it('derives a URL\'s Domain Name or IP Address from its host on read, never storing it', function (): void {
    $s = ObservationScene::make();
    $url = $s->record('url', ['value' => 'https://evil.example/a']);
    $ipUrl = $s->record('url', ['value' => 'http://203.0.113.9:8080/a']);

    $s->analyst->get(OBSERVATIONS."/{$url}")->assertOk()->assertJsonMissingPath('attributes.domain');

    $domain = $s->record('domain_name', ['name' => 'evil.example']);
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);

    $s->analyst->get(OBSERVATIONS."/{$url}")->assertOk()->assertJsonPath('attributes.domain', $domain);
    $s->analyst->get(OBSERVATIONS."/{$ipUrl}")->assertOk()->assertJsonPath('attributes.domain', $ip);
    $s->analyst->get(OBSERVATIONS.'?kind=url')->assertOk()->assertJsonPath('0.attributes.domain', $domain);
    expect(DB::table('observations')->where('code', $url)->value('details'))->not->toContain('domain');
});

it('records Network Traffic keyed by ends, destination port, protocols and start', function (): void {
    $s = ObservationScene::make();
    $src = $s->record('ip_address', ['address' => '10.0.0.5']);
    $dst = $s->record('ip_address', ['address' => '203.0.113.9']);
    $flow = [
        'kind' => 'network_traffic', 'src' => $src, 'dst' => $dst, 'src_port' => 51514, 'dst_port' => 443, 'protocols' => ['IPv4', 'TCP'],
        'start' => '2026-11-28T02:00:00+01:00', 'end' => '2026-11-28T02:00:09Z', 'bytes_out' => 1200, 'bytes_in' => 98000, 'packets' => 120,
    ];

    $s->analyst->post(OBSERVATIONS, $flow)->assertCreated()
        ->assertJsonPath('code', 'NT-001')
        ->assertJsonPath('attributes.src', $src)
        ->assertJsonPath('attributes.dst', $dst)
        ->assertJsonPath('attributes.protocols', ['ipv4', 'tcp'])
        ->assertJsonPath('attributes.start', '2026-11-28T01:00:00.000Z')
        ->assertJsonPath('attributes.bytes_in', 98000);
    $s->analyst->post(OBSERVATIONS, [...$flow, 'src_port' => 51515, 'bytes_out' => 1])->assertConflict();
    $s->analyst->post(OBSERVATIONS, [...$flow, 'start' => '2026-11-28T01:00:01Z'])->assertCreated()->assertJsonPath('code', 'NT-002');
    $s->analyst->post(OBSERVATIONS, [...$flow, 'dst_port' => 80])->assertCreated();
    $s->analyst->post(OBSERVATIONS, [...$flow, 'src' => null, 'dst_port' => 8080])->assertCreated()->assertJsonPath('attributes.src', null);
});

it('links Network Traffic to the Process that opened it', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'ws-07']);
    $process = $s->record('process', ['host' => $host, 'process_guid' => '{abc}']);
    $dst = $s->record('ip_address', ['address' => '203.0.113.9']);
    $flow = ['kind' => 'network_traffic', 'dst' => $dst, 'protocols' => ['tcp'], 'start' => '2026-11-28T01:00:00Z'];

    $s->analyst->post(OBSERVATIONS, [...$flow, 'process' => $process])->assertCreated()->assertJsonPath('attributes.process', $process);
    $s->analyst->post(OBSERVATIONS, [...$flow, 'process' => $host])->assertUnprocessable()->assertJsonValidationErrors('process');
});

it('refuses a bad Network Traffic', function (): void {
    $s = ObservationScene::make();
    $ip = $s->record('ip_address', ['address' => '10.0.0.5']);
    $host = $s->record('host', ['name' => 'ws-07']);
    $base = ['kind' => 'network_traffic', 'dst' => $ip, 'protocols' => ['tcp'], 'start' => '2026-11-28T01:00:00Z'];

    $s->analyst->post(OBSERVATIONS, [...$base, 'dst' => null])->assertUnprocessable()->assertJsonValidationErrors('dst');
    $s->analyst->post(OBSERVATIONS, [...$base, 'protocols' => []])->assertUnprocessable()->assertJsonValidationErrors('protocols');
    $s->analyst->post(OBSERVATIONS, [...$base, 'start' => '2026-11-28T01:00:00'])->assertUnprocessable()->assertJsonValidationErrors('start');
    $s->analyst->post(OBSERVATIONS, [...$base, 'end' => '2026-11-28T00:59:59Z'])->assertUnprocessable()->assertJsonValidationErrors('end');
    $s->analyst->post(OBSERVATIONS, [...$base, 'dst_port' => 70000])->assertUnprocessable()->assertJsonValidationErrors('dst_port');
    $s->analyst->post(OBSERVATIONS, [...$base, 'src' => $ip])->assertUnprocessable()->assertJsonValidationErrors('dst');
    $s->analyst->post(OBSERVATIONS, [...$base, 'dst' => $host])->assertUnprocessable()->assertJsonValidationErrors('dst');
    $s->analyst->post(OBSERVATIONS, [...$base, 'dst' => 'IP-999'])->assertUnprocessable()->assertJsonValidationErrors('dst');
});

it('lets a Process drop a File and communicate with a Domain Name', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $host = $s->record('host', ['name' => 'ws-07']);
    $process = $s->record('process', ['host' => $host, 'process_guid' => '{abc}']);
    $file = $s->record('file', ['host' => $host, 'path' => 'C:\\x\\a.exe']);
    $domain = $s->record('domain_name', ['name' => 'evil.example']);
    $cite = [['evidence' => 'EV-001']];
    $rel = '/api/incidents/INC-0001/relationships';

    $s->analyst->post($rel, ['type' => 'drops', 'source' => $process, 'target' => $file, 'citations' => $cite])->assertCreated();
    $s->analyst->post($rel, ['type' => 'communicates-with', 'source' => $process, 'target' => $domain, 'citations' => $cite])->assertCreated();
    $s->analyst->post($rel, ['type' => 'drops', 'source' => $file, 'target' => $process, 'citations' => $cite])->assertUnprocessable();
});

it('shortens the display name and natural key of a very long Registry Key path', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'ws-07']);
    $key = 'HKLM\\SOFTWARE\\'.str_repeat('Vendor\\', 80).'Leaf';

    $created = $s->analyst->post(OBSERVATIONS, ['kind' => 'registry_key', 'host' => $host, 'key' => $key, 'value_name' => 'Run'])->assertCreated();
    $name = Json::string($created, 'name');

    expect(mb_strlen($name))->toBe(255)->and($name)->toEndWith('Leaf\\Run');
    $s->analyst->post(OBSERVATIONS, ['kind' => 'registry_key', 'host' => $host, 'key' => strtolower($key), 'value_name' => 'RUN'])->assertConflict();
});
