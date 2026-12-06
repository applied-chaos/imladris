<?php

declare(strict_types=1);

use App\Models\Principal;
use App\Observations\Observation;
use App\ReferenceData\ReferenceItem;
use App\ReferenceData\RefKind;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;
use Tests\Support\Web;

/** @return list<string> */
function only(ObservationScene $s, string $filter): array
{
    $r = $s->get('observations?filter='.rawurlencode($filter))->assertOk();

    return Json::column($r, 'code');
}

it('takes a comma list of kinds as OR', function (): void {
    $s = ObservationScene::make();
    $h = $s->record('host', ['name' => 'fs-01']);
    $ip = $s->record('ip_address', ['address' => '10.0.0.1']);
    $d = $s->record('domain_name', ['name' => 'example.com']);

    expect(only($s, 'kind:host,ip_address'))->toBe([$h, $ip])
        ->and(only($s, 'kind:HOST'))->toBe([$h])
        ->and(only($s, '-kind:host,ip_address'))->toBe([$d]);
    $s->get('observations?filter=kind:host,nope')->assertUnprocessable()->assertJsonPath('errors.filter.0', 'Bad value "host,nope" for "kind"');
    $s->get('observations?filter=kind:host,')->assertUnprocessable();
});

it('matches details by equality and containment, case-insensitively, over scalars and lists', function (): void {
    $s = ObservationScene::make();
    $win = $s->record('host', ['name' => 'fs-01', 'os' => 'Windows Server 2022']);
    $lin = $s->record('host', ['name' => 'web-02', 'os' => 'Ubuntu']);
    $host = $s->record('host', ['name' => 'db-03']);
    $svc = $s->record('service', ['port' => 445, 'protocol' => 'tcp', 'host' => $host]);

    expect(only($s, 'attr:os=ubuntu'))->toBe([$lin])
        ->and(only($s, 'attr:os~windows'))->toBe([$win])
        ->and(only($s, 'attr:os~server'))->toBe([$win])
        ->and(only($s, 'attr:os=windows'))->toBe([])
        ->and(only($s, 'attr:port=445'))->toBe([$svc])
        ->and(only($s, 'kind:service attr:protocol=TCP'))->toBe([$svc])
        ->and(only($s, '-attr:os~windows kind:host'))->toBe([$lin, $host])
        ->and(only($s, 'attr:os~%'))->toBe([]);
    $s->get('observations?filter='.rawurlencode('attr:os'))->assertUnprocessable();
    $s->get('observations?filter='.rawurlencode('attr:Bad-Name=x'))->assertUnprocessable();
    $s->get('observations?filter='.rawurlencode("attr:os') or 1=1--=x"))->assertUnprocessable();
    $s->get('observations?filter='.rawurlencode('attr:os='))->assertUnprocessable();

    DB::table('observations')->where('code', $win)->update(['details' => json_encode(['tags' => ['Alpha', 'beta']])]);
    expect(only($s, 'attr:tags=ALPHA'))->toBe([$win])
        ->and(only($s, 'attr:tags~et'))->toBe([$win])
        ->and(only($s, 'attr:tags=et'))->toBe([]);
});

it('matches IP addresses within a CIDR, IPv4 and IPv6, and never errors on other kinds', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $a = $s->record('ip_address', ['address' => '10.1.2.3']);
    $b = $s->record('ip_address', ['address' => '192.168.0.9']);
    $v6 = $s->record('ip_address', ['address' => '2001:db8::5']);

    expect(only($s, 'ip:10.0.0.0/8'))->toBe([$a])
        ->and(only($s, 'ip:192.168.0.9'))->toBe([$b])
        ->and(only($s, 'ip:0.0.0.0/0'))->toBe([$a, $b])
        ->and(only($s, 'ip:2001:db8::/32'))->toBe([$v6])
        ->and(only($s, 'ip:2001:db8::5'))->toBe([$v6])
        ->and(only($s, '-ip:10.0.0.0/8 kind:ip_address'))->toBe([$b, $v6])
        ->and(only($s, '-ip:10.0.0.0/8'))->toContain($host);
    foreach (['ip:10.0.0.0/33', 'ip:nope', 'ip:10.0.0.0/', 'ip:2001:db8::/129', 'ip:1.2.3.4/x'] as $bad) {
        $s->get('observations?filter='.rawurlencode($bad))->assertUnprocessable();
    }
});

it('filters by live Verdicts, with none for unjudged', function (): void {
    $s = ObservationScene::make();
    $bad = $s->record('ip_address', ['address' => '10.0.0.1']);
    $weak = $s->record('ip_address', ['address' => '10.0.0.2']);
    $quiet = $s->record('ip_address', ['address' => '10.0.0.3']);
    ObservationScene::evidence();
    $post = fn (string $code, string $verdict) => $s->analyst->post("/api/incidents/INC-0001/observations/{$code}/verdicts", [
        'verdict' => $verdict, 'citations' => [['evidence' => 'EV-001']],
    ])->assertCreated();
    $post($bad, 'malicious');
    $post($weak, 'suspicious');
    $s->agent->post("/api/incidents/INC-0001/observations/{$quiet}/verdicts", ['verdict' => 'benign', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    DB::table('verdicts')->where('verdict', 'benign')->update(['review_state' => 'rejected']);

    expect(only($s, 'verdict:malicious'))->toBe([$bad])
        ->and(only($s, 'verdict:SUSPICIOUS'))->toBe([$weak])
        ->and(only($s, 'verdict:benign'))->toBe([])
        ->and(only($s, 'verdict:none'))->toBe([$quiet])
        ->and(only($s, '-verdict:malicious'))->toBe([$weak, $quiet])
        ->and(only($s, 'verdict:unknown'))->toBe([]);
    DB::table('verdicts')->where('verdict', 'malicious')->update(['deleted_at' => now()]);
    expect(only($s, 'verdict:malicious'))->toBe([]);
    $s->get('observations?filter=verdict:evil')->assertUnprocessable();
});

it('filters by Relationships in either direction, optionally of one type', function (): void {
    $s = ObservationScene::make();
    $h = $s->record('host', ['name' => 'fs-01']);
    $ip = $s->record('ip_address', ['address' => '10.0.0.1']);
    $d = $s->record('domain_name', ['name' => 'example.com']);
    $other = $s->record('ip_address', ['address' => '10.0.0.2']);
    ObservationScene::relate($d, $ip, 'resolves-to');
    ObservationScene::relate($h, $ip, 'related-to');
    $gone = ObservationScene::relate($other, $h, 'related-to');
    $gone->tombstone($gone->version, Principal::query()->where('username', 'analyst')->firstOrFail());

    expect(only($s, "related:{$ip}"))->toBe([$h, $d])
        ->and(only($s, "related:{$d}"))->toBe([$ip])
        ->and(only($s, "related:{$ip}/resolves-to"))->toBe([$d])
        ->and(only($s, "related:{$ip}/related-to"))->toBe([$h])
        ->and(only($s, "related:{$h}"))->toBe([$ip])
        ->and(only($s, "-related:{$ip}"))->toBe([$ip, $other])
        ->and(only($s, 'related:HO-099'))->toBe([]);
    foreach (['related:nope', "related:{$ip}/nope", 'related:'.$ip.'/'] as $bad) {
        $s->get('observations?filter='.rawurlencode($bad))->assertUnprocessable();
    }
});

it('lists what is on a Host', function (): void {
    $s = ObservationScene::make();
    $h = $s->record('host', ['name' => 'fs-01']);
    $h2 = $s->record('host', ['name' => 'fs-02']);
    $svc = $s->record('service', ['port' => 22, 'protocol' => 'tcp', 'host' => $h]);
    $file = $s->record('file', ['name' => 'a.exe', 'sha256' => str_repeat('a', 64), 'host' => $h]);
    $key = $s->record('registry_key', ['key' => 'HKLM\\Software\\Run', 'host' => $h]);
    $svc2 = $s->record('service', ['port' => 22, 'protocol' => 'tcp', 'host' => $h2]);

    expect(only($s, "on:{$h}"))->toBe([$svc, $file, $key])
        ->and(only($s, "on:{$h2}"))->toBe([$svc2])
        ->and(only($s, "kind:service -on:{$h}"))->toBe([$svc2]);
    $s->get('observations?filter=on:x')->assertUnprocessable();
});

it('matches Observations linked to an Event whose Clock Skew-applied time falls in the range', function (): void {
    $s = ObservationScene::make();
    $skewed = $s->record('host', ['name' => 'skewed']);
    $plain = $s->record('host', ['name' => 'plain']);
    $never = $s->record('host', ['name' => 'never']);
    $user = $s->record('user_account', ['account_type' => 'windows-domain', 'login' => 'CORP\\bob']);
    ObservationScene::evidence();
    TimelineScene::skew($s, $skewed, 86400)->assertSuccessful();
    TimelineScene::event($s, ['time' => '2026-11-10T23:00:00Z', 'observations' => [$skewed, $user]]);
    TimelineScene::event($s, ['time' => '2026-11-20T10:00:00Z', 'observations' => [$plain]]);

    expect(only($s, 'seen:2026-11-11'))->toBe([$skewed, $user])
        ->and(only($s, 'seen:2026-11-10'))->toBe([])
        ->and(only($s, 'seen:>=2026-11-12'))->toBe([$plain])
        ->and(only($s, 'seen:2026-11-01..2026-11-30 kind:host'))->toBe([$skewed, $plain])
        ->and(only($s, 'seen:<2026-11-15'))->toBe([$skewed, $user])
        ->and(only($s, '-seen:2026-11-01..2026-11-30 kind:host'))->toBe([$never]);

    $event = DB::table('events')->orderBy('position')->first();
    DB::table('events')->where('id', $event?->id)->update(['deleted_at' => now()]);
    expect(only($s, 'seen:2026-11-11'))->toBe([]);
    $s->get('observations?filter=seen:soon')->assertUnprocessable();
});

it('ignores a proposed Clock Skew and uses the lowest-coded skewed Host', function (): void {
    $s = ObservationScene::make();
    $h1 = $s->record('host', ['name' => 'one']);
    $h2 = $s->record('host', ['name' => 'two']);
    ObservationScene::evidence();
    TimelineScene::skew($s, $h1, 3600, as: $s->agent)->assertSuccessful();
    TimelineScene::skew($s, $h2, 172800)->assertSuccessful();
    TimelineScene::event($s, ['time' => '2026-11-10T12:00:00Z', 'observations' => [$h1, $h2]]);

    expect(only($s, 'seen:2026-11-12'))->toBe([$h1, $h2])
        ->and(only($s, 'seen:2026-11-10'))->toBe([]);
});

it('hides merge tombstones by default and shows them with merged', function (): void {
    $s = ObservationScene::make();
    $a = $s->record('host', ['name' => 'a']);
    $b = $s->record('host', ['name' => 'b']);
    $c = $s->record('host', ['name' => 'c']);
    DB::table('observations')->where('code', $b)->update(['merged_into_id' => Observation::query()->where('code', $a)->value('id')]);

    expect(only($s, 'kind:host'))->toBe([$a, $c])
        ->and(only($s, 'merged:no'))->toBe([$a, $c])
        ->and(only($s, 'merged:include'))->toBe([$a, $b, $c])
        ->and(only($s, 'merged:only'))->toBe([$b])
        ->and(only($s, '-merged:only'))->toBe([$a, $c])
        ->and(only($s, 'merged:include kind:host c'))->toBe([$c]);
    $s->get('observations?filter=merged:maybe')->assertUnprocessable();
    $s->get('observations?filter=merged:only&limit=1')->assertHeader('X-Total-Count', '1');

    Web::asNamed('viewer')->get('/incidents/INC-0001/observations?filter=merged:only')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('list.total', 1)->where('list.rows.0.observation.code', $b));
    Web::asNamed('viewer')->get('/incidents/INC-0001/observations?filter=merged:include')
        ->assertInertia(fn (AssertableInertia $p) => $p->where('list.total', 3));
    Web::asNamed('viewer')->get('/incidents/INC-0001/observations')
        ->assertInertia(fn (AssertableInertia $p) => $p->where('list.total', 2));
});

it('filters Exposures by CVE, CVSS and KEV through the Vulnerability item', function (): void {
    Http::fake();
    $s = ObservationScene::make();
    $author = Principal::query()->where('username', 'analyst')->firstOrFail();
    $item = function (string $cve, array $details) use ($author): void {
        ReferenceItem::query()->create([
            'kind' => RefKind::Vulnerability, 'code' => 'REF-VU-'.substr($cve, -4), 'natural_key' => strtolower($cve),
            'external_id' => $cve, 'name' => $cve, 'details' => $details, 'author_id' => $author->id,
        ]);
    };
    $item('CVE-2024-1111', ['cvss_score' => 9.8, 'external_references' => [['source' => 'cisa-kev']]]);
    $item('CVE-2024-2222', ['cvss_score' => 5.0]);
    $item('CVE-2024-3333', ['cvss_score' => 7]);
    $host = $s->record('host', ['name' => 'fs-01']);
    $exp = fn (string $cve): string => $s->record('exposure', ['target' => $host, 'vulnerability' => $cve]);
    $hi = $exp('CVE-2024-1111');
    $mid = $exp('CVE-2024-2222');
    $seven = $exp('CVE-2024-3333');

    expect(only($s, 'cve:cve-2024-2222'))->toBe([$mid])
        ->and(only($s, 'cvss:>=7'))->toBe([$hi, $seven])
        ->and(only($s, 'cvss:>7'))->toBe([$hi])
        ->and(only($s, 'cvss:<7'))->toBe([$mid])
        ->and(only($s, 'cvss:<=5'))->toBe([$mid])
        ->and(only($s, 'cvss:5..7'))->toBe([$mid, $seven])
        ->and(only($s, 'cvss:7'))->toBe([$seven])
        ->and(only($s, '-cvss:>=7 kind:exposure'))->toBe([$mid])
        ->and(only($s, 'kev:yes'))->toBe([$hi])
        ->and(only($s, 'kev:no'))->toBe([$mid, $seven])
        ->and(only($s, '-kev:yes kind:exposure'))->toBe([$mid, $seven])
        ->and(only($s, 'kev:yes cvss:>=9'))->toBe([$hi]);
    foreach (['cve:nope', 'cvss:high', 'kev:maybe', 'cvss:>=', 'cve:CVE-1-2'] as $bad) {
        $s->get('observations?filter='.rawurlencode($bad))->assertUnprocessable();
    }
});

it('answers 422 for a non-date in created', function (): void {
    $s = ObservationScene::make();
    $s->get('observations?filter=created:soon')->assertUnprocessable();
});
