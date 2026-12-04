<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Support\Arr;

final readonly class Claims
{
    public function __construct(
        public string $issuer,
        public string $subject,
        public string $username,
        public string $displayName,
        public bool $isAdmin,
    ) {}

    /**
     * @param  array<mixed>  $userinfo
     *
     * @throws InvalidIdentity
     */
    public static function fromUserinfo(array $userinfo): self
    {
        $subject = $userinfo['sub'] ?? null;
        $username = Arr::get($userinfo, config()->string('oidc.username_claim'));

        if (! is_string($subject) || $subject === '' || ! is_string($username) || $username === '') {
            throw new InvalidIdentity('The identity provider did not return a subject and username.');
        }

        $groups = Arr::get($userinfo, config()->string('oidc.groups_claim'), []);
        $name = $userinfo['name'] ?? null;

        return new self(
            issuer: rtrim(config()->string('oidc.issuer'), '/'),
            subject: $subject,
            username: $username,
            displayName: is_string($name) && $name !== '' ? $name : $username,
            isAdmin: is_array($groups) && in_array(config()->string('oidc.admin_group'), $groups, true),
        );
    }
}
