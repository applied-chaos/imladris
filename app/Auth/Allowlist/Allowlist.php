<?php

declare(strict_types=1);

namespace App\Auth\Allowlist;

use App\Auth\ProviderIdentity;
use App\Auth\SignInProviders;
use App\Data\AllowlistData;
use App\Data\AllowlistEntryData;

/** Deny by default: a person is let in only when one of their identities matches an entry (ADR 0025). */
final readonly class Allowlist
{
    public function __construct(private SignInProviders $providers) {}

    /**
     * Entries from the environment (read-only) first, then the live entries Admins manage.
     *
     * @return list<AllowlistRule>
     */
    public function rules(): array
    {
        $rules = [];
        foreach (['signin.allowlist' => false, 'signin.admins' => true] as $key => $admin) {
            foreach (config()->array($key, []) as $text) {
                $rule = is_string($text) ? AllowlistRule::parse($text, $admin) : null;
                if ($rule !== null) {
                    $rules[] = $rule;
                }
            }
        }
        foreach (AllowlistEntry::query()->with('author')->orderBy('kind')->orderBy('provider')->orderBy('value')->get() as $entry) {
            $rules[] = $entry->rule();
        }

        return $rules;
    }

    public function data(): AllowlistData
    {
        return new AllowlistData(
            array_map(AllowlistEntryData::fromRule(...), $this->rules()),
            $this->providers->primary(),
            $this->providers->enabled(),
        );
    }

    /**
     * @param  iterable<ProviderIdentity>  $identities
     */
    public function admission(iterable $identities): Admission
    {
        $primary = $this->providers->primary();
        $allowed = false;
        $admin = false;
        $rules = $this->rules();
        foreach ($identities as $identity) {
            foreach ($rules as $rule) {
                if ($rule->matches($identity, $primary)) {
                    $allowed = true;
                    $admin = $admin || $rule->isAdmin;
                }
            }
        }

        return $allowed ? Admission::allowed($admin) : Admission::refused();
    }
}
