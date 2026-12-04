<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Auth\CliClient;

use function Pest\Laravel\postJson;

/** The CLI side of the device grant, with the approval done by a signed-in browser session. */
final class DeviceLogin
{
    public const string GRANT = 'urn:ietf:params:oauth:grant-type:device_code';

    /**
     * @return array{device_code: string, user_code: string, verification_uri: string, interval: int}
     */
    public static function start(): array
    {
        /** @var array{device_code: string, user_code: string, verification_uri: string, interval: int} */
        return postJson('/oauth/device/code', ['client_id' => CliClient::ID, 'scope' => ''])
            ->assertOk()
            ->json();
    }

    public static function approve(BrowserSession $browser, string $userCode): void
    {
        $page = $browser->get('/oauth/device/authorize?user_code='.$userCode, json: false);
        $page->assertOk();
        preg_match('/name="auth_token" value="([^"]+)"/', (string) $page->getContent(), $match);
        assert(isset($match[1]));

        $browser->post('/oauth/device/authorize', ['auth_token' => $match[1]])->assertRedirect(route('passport.device'));
    }

    /**
     * @return array{access_token: string, refresh_token: string, expires_in: int}
     */
    public static function tokens(string $deviceCode): array
    {
        /** @var array{access_token: string, refresh_token: string, expires_in: int} */
        return postJson('/oauth/token', [
            'grant_type' => self::GRANT,
            'device_code' => $deviceCode,
            'client_id' => CliClient::ID,
        ])->assertOk()->json();
    }
}
