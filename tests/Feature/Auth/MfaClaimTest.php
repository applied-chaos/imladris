<?php

declare(strict_types=1);

use App\Auth\RecheckGroups;
use App\Auth\RecheckResult;
use App\Models\Principal;
use Tests\Support\FakeGithub;
use Tests\Support\FakeIdentityProvider;

use function Pest\Laravel\assertAuthenticated;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\travel;

it('signs in without checking anything while no claim is required', function (): void {
    FakeIdentityProvider::install();

    FakeGithub::signIn('oidc')->assertRedirect('/');

    assertAuthenticated();
});

it('admits a sign-in whose ID token carries a required amr or acr value', function (array $required, ?array $amr, ?string $acr): void {
    config(['oidc.required_amr' => $required['amr'] ?? [], 'oidc.required_acr' => $required['acr'] ?? []]);
    FakeIdentityProvider::install(amr: $amr === null ? null : array_values(array_filter($amr, is_string(...))), acr: $acr);

    FakeGithub::signIn('oidc')->assertRedirect('/');

    assertAuthenticated();
})->with([
    'one of several amr values' => [['amr' => ['mfa', 'hwk']], ['pwd', 'hwk'], null],
    'acr' => [['acr' => ['urn:mfa']], null, 'urn:mfa'],
    'both required, both met' => [['amr' => ['mfa'], 'acr' => ['urn:mfa']], ['mfa'], 'urn:mfa'],
]);

it('refuses a sign-in that lacks the required claim, says why and writes nothing', function (array $required, ?array $amr, ?string $acr, string $why): void {
    config(['oidc.required_amr' => $required['amr'] ?? [], 'oidc.required_acr' => $required['acr'] ?? []]);
    FakeIdentityProvider::install(amr: $amr === null ? null : array_values(array_filter($amr, is_string(...))), acr: $acr);

    FakeGithub::signIn('oidc')->assertForbidden()->assertSee('second factor')->assertSee($why);

    assertGuest();
    expect(Principal::query()->count())->toBe(0);
})->with([
    'no amr claim at all' => [['amr' => ['mfa']], null, null, 'mfa'],
    'amr without a required value' => [['amr' => ['mfa', 'otp']], ['pwd'], null, 'mfa, otp'],
    'wrong acr' => [['acr' => ['urn:mfa']], null, 'urn:basic', 'urn:mfa'],
    'amr met but acr missing' => [['amr' => ['mfa'], 'acr' => ['urn:mfa']], ['mfa'], null, 'urn:mfa'],
]);

it('does not ask for the claim again when the group recheck refreshes the identity', function (): void {
    config(['oidc.required_amr' => ['mfa']]);
    $idp = FakeIdentityProvider::install(amr: ['mfa']);
    FakeGithub::signIn('oidc')->assertRedirect('/');
    $idp->amr = null;

    travel(20)->minutes();

    expect(app(RecheckGroups::class)(Principal::query()->sole()))->toBe(RecheckResult::Current)
        ->and($idp->refreshes)->toBe(1);
});
