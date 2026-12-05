<?php

declare(strict_types=1);

use App\Accounts\AvatarChoice;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\BrowserSession;
use Tests\Support\FakeGithub;
use Tests\Support\FakeIdentityProvider;
use Tests\Support\Images;
use Tests\Support\Json;
use Tests\Support\Web;

use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;

beforeEach(function (): void {
    Storage::fake();
});

/** @return array{int, int, int} width, height, image type of a stored or served image */
function imageFacts(string $bytes): array
{
    $info = getimagesizefromstring($bytes);
    expect($info)->not->toBeFalse();
    assert(is_array($info));

    return [$info[0], $info[1], $info[2]];
}

function fakePicture(string $url, string $body, int $status = 200): void
{
    Http::fake([$url => Http::response($body, $status, ['Content-Type' => 'image/png'])]);
}

function signedIn(): Principal
{
    return Principal::factory()->create();
}

describe('display name', function (): void {
    it('is set, shown everywhere, and reset to the sign-in name', function (): void {
        $person = signedIn();
        $api = Api::as($person);

        $api->patch('/api/account', ['preferred_name' => '  Jo the Lead '])->assertOk()
            ->assertJson(['display_name' => 'Jo the Lead', 'preferred_name' => 'Jo the Lead', 'provider_name' => $person->display_name]);
        $api->get('/api/me')->assertJson(['display_name' => 'Jo the Lead']);

        $api->patch('/api/account', ['preferred_name' => null])->assertOk()
            ->assertJson(['display_name' => $person->display_name, 'preferred_name' => null]);
    });

    it('refuses a name over 100 characters', function (): void {
        Api::as(signedIn())->patch('/api/account', ['preferred_name' => str_repeat('a', 101)])->assertUnprocessable();
    });

    it('survives a later sign-in that brings a different provider name', function (): void {
        $idp = FakeIdentityProvider::install();
        BrowserSession::login();
        $person = Principal::query()->sole();
        expect($person->display_name)->toBe('Jo Okafor');
        Api::as($person)->patch('/api/account', ['preferred_name' => 'Chosen'])->assertOk();

        $idp->claims['name'] = 'Joanna Okafor';
        BrowserSession::login();

        $person->refresh();
        expect($person->display_name)->toBe('Joanna Okafor')->and($person->preferred_name)->toBe('Chosen')->and($person->effectiveName())->toBe('Chosen');
    });
});

describe('provider picture', function (): void {
    it('is fetched, re-encoded and kept for an OIDC picture claim', function (): void {
        FakeIdentityProvider::install(picture: 'https://pics.test/jo.png');
        fakePicture('https://pics.test/jo.png', Images::png(300, 180));

        BrowserSession::login();

        $person = Principal::query()->sole();
        $stored = Storage::get("avatars/{$person->id}/provider.webp");
        expect($stored)->not->toBeNull();
        assert(is_string($stored));
        expect(imageFacts($stored))->toBe([256, 256, IMAGETYPE_WEBP])
            ->and($person->provider_avatar_hash)->toBe(hash('sha256', $stored))
            ->and($person->provider_avatar_identity_id)->toBe($person->identities()->sole()->id)
            ->and($person->avatar_choice)->toBe(AvatarChoice::Provider);
    });

    it('is fetched for a GitHub avatar_url', function (): void {
        FakeGithub::install(avatarUrl: 'https://avatars.githubusercontent.test/u/1');
        fakePicture('https://avatars.githubusercontent.test/u/1', Images::png());

        FakeGithub::signIn('github')->assertRedirect('/');

        expect(Principal::query()->sole()->provider_avatar_hash)->not->toBeNull();
    });

    it('is refused, with sign-in still succeeding, when it is not an image, too large or not https', function (string $url, string $body): void {
        FakeIdentityProvider::install(picture: $url);
        fakePicture($url, $body);

        BrowserSession::login();

        $person = Principal::query()->sole();
        expect($person->provider_avatar_hash)->toBeNull()->and(Storage::allFiles())->toBe([]);
        if (str_starts_with($url, 'http://')) {
            Http::assertNotSent(fn (Request $request): bool => $request->url() === $url);
        }
    })->with([
        'html' => ['https://pics.test/a', '<html>not an image</html>'],
        'svg' => ['https://pics.test/b', Images::svg()],
        'too large' => ['https://pics.test/c', Images::png().str_repeat("\0", 2 * 1024 * 1024)],
        'plain http' => ['http://pics.test/d', Images::png()],
    ]);

    it('keeps the previous copy when a later fetch fails', function (): void {
        $idp = FakeIdentityProvider::install(picture: 'https://pics.test/jo.png');
        fakePicture('https://pics.test/jo.png', Images::png());
        BrowserSession::login();
        $hash = Principal::query()->sole()->provider_avatar_hash;

        fakePicture('https://pics.test/jo.png', 'gone', 500);
        $idp->claims['name'] = 'Jo again';
        BrowserSession::login();

        expect(Principal::query()->sole()->provider_avatar_hash)->toBe($hash);
    });

    it('is refreshed on the 15 minute recheck only when the URL changes', function (): void {
        $idp = FakeIdentityProvider::install(picture: 'https://pics.test/one.png');
        fakePicture('https://pics.test/one.png', Images::png());
        fakePicture('https://pics.test/two.png', Images::png(80, 80));
        $browser = BrowserSession::login();
        $first = Principal::query()->sole()->provider_avatar_hash;

        travel(16)->minutes();
        $browser->get('/api/me')->assertOk();
        $fetches = fn (string $url): int => Http::recorded(fn (Request $r): bool => $r->url() === $url)->count();
        expect($fetches('https://pics.test/one.png'))->toBe(1);

        $idp->claims['picture'] = 'https://pics.test/two.png';
        travel(16)->minutes();
        $browser->get('/api/me')->assertOk();

        expect($fetches('https://pics.test/two.png'))->toBe(1)->and(Principal::query()->sole()->provider_avatar_hash)->not->toBe($first);
    });
});

describe('upload', function (): void {
    it('stores a re-encoded 256x256 WebP and makes it the avatar', function (): void {
        $person = signedIn();
        $file = UploadedFile::fake()->createWithContent('me.png', Images::png(500, 300));

        $response = Api::as($person)->upload('/api/account/avatar', [], ['image' => $file])->assertCreated();

        $person->refresh();
        $stored = Storage::get("avatars/{$person->id}/upload.webp");
        assert(is_string($stored));
        expect(imageFacts($stored))->toBe([256, 256, IMAGETYPE_WEBP])
            ->and($person->avatar_choice)->toBe(AvatarChoice::Upload)
            ->and(Json::string($response, 'avatar_url'))->toContain($person->upload_avatar_hash ?? 'missing');
    });

    it('drops EXIF and every other metadata byte', function (): void {
        $person = signedIn();
        $source = Images::jpegWithExif();
        expect($source)->toContain('SECRET-GPS-POSITION');

        Api::as($person)->upload('/api/account/avatar', [], ['image' => UploadedFile::fake()->createWithContent('p.jpg', $source)])->assertCreated();

        $stored = Storage::get("avatars/{$person->id}/upload.webp");
        assert(is_string($stored));
        expect($stored)->not->toContain('SECRET-GPS-POSITION');
        expect($stored)->not->toContain('Exif');
        expect(imageFacts($stored))->toBe([256, 256, IMAGETYPE_WEBP]);
    });

    it('rejects SVG, non-images and oversize files', function (string $name, string $content): void {
        $person = signedIn();

        Api::as($person)->upload('/api/account/avatar', [], ['image' => UploadedFile::fake()->createWithContent($name, $content)])->assertUnprocessable();

        expect(Storage::allFiles())->toBe([])->and($person->refresh()->upload_avatar_hash)->toBeNull();
    })->with([
        'svg' => ['a.svg', Images::svg()],
        'svg named png' => ['a.png', Images::svg()],
        'text' => ['a.png', 'hello'],
        'oversize' => ['a.png', Images::png().str_repeat("\0", 5 * 1024 * 1024)],
    ]);

    it('lets the person switch between provider, upload and initials and remove the upload', function (): void {
        FakeIdentityProvider::install(picture: 'https://pics.test/jo.png');
        fakePicture('https://pics.test/jo.png', Images::png());
        BrowserSession::login();
        $person = Principal::query()->sole();
        $api = Api::as($person);

        $api->patch('/api/account', ['avatar_choice' => 'upload'])->assertUnprocessable();
        $api->upload('/api/account/avatar', [], ['image' => UploadedFile::fake()->createWithContent('a.png', Images::png())])->assertCreated();
        $api->patch('/api/account', ['avatar_choice' => 'provider'])->assertOk()->assertJson(['avatar_choice' => 'provider']);
        $api->patch('/api/account', ['avatar_choice' => 'none'])->assertOk()->assertJson(['avatar_choice' => 'none', 'avatar_url' => null]);
        $api->patch('/api/account', ['avatar_choice' => 'upload'])->assertOk();

        $api->delete('/api/account/avatar')->assertOk()->assertJson(['avatar_choice' => 'provider', 'upload_avatar_url' => null]);
        expect(Storage::exists("avatars/{$person->id}/upload.webp"))->toBeFalse();
    });

    it('is for people only', function (): void {
        $agent = Principal::factory()->create(['kind' => PrincipalKind::Agent, 'username' => 'agent:x']);

        Web::as($agent)->getJson('/api/account')->assertForbidden();
        Web::as($agent)->get('/account')->assertNotFound();
    });
});

describe('serving', function (): void {
    it('needs a session and answers the stored image with long cache headers', function (): void {
        $person = signedIn();
        Api::as($person)->upload('/api/account/avatar', [], ['image' => UploadedFile::fake()->createWithContent('a.png', Images::png())])->assertCreated();
        $person->refresh();
        $url = "/avatars/{$person->id}/{$person->upload_avatar_hash}";

        get($url)->assertRedirect('/login');

        $response = Web::as(signedIn())->get($url)->assertOk();
        expect($response->headers->get('Content-Type'))->toBe('image/webp')
            ->and($response->headers->get('Cache-Control'))->toContain('max-age=31536000')
            ->and($response->headers->get('ETag'))->toBe('"'.$person->upload_avatar_hash.'"')
            ->and($response->getContent())->toBe(Storage::get("avatars/{$person->id}/upload.webp"));
    });

    it('answers 404 for a hash that is not one of the person\'s pictures', function (): void {
        $person = signedIn();

        Web::as($person)->get("/avatars/{$person->id}/".str_repeat('a', 64))->assertNotFound();
    });

    it('puts the avatar URL in the shared user prop', function (): void {
        $person = signedIn();
        Api::as($person)->upload('/api/account/avatar', [], ['image' => UploadedFile::fake()->createWithContent('a.png', Images::png())])->assertCreated();

        Web::as($person->refresh())->get('/incidents')->assertInertia(
            fn (AssertableInertia $page) => $page->where('auth.user.avatar_url', "/avatars/{$person->id}/{$person->upload_avatar_hash}"),
        );
    });
});

describe('page and sign-out', function (): void {
    it('renders the account page with the profile and identities', function (): void {
        FakeIdentityProvider::install();
        BrowserSession::login();
        $person = Principal::query()->sole();

        Web::as($person)->get('/account')->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->component('Account/Index')
                ->where('account.username', 'j.okafor')
                ->where('account.identities.0.provider', 'oidc'),
        );
    });

    it('signs out', function (): void {
        Web::as(signedIn())->post('/logout')->assertRedirect('/login');

        assertGuest();
    });
});
