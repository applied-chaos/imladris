# Decision: Several sign-in providers, linked by verified email, behind an allowlist

Status: accepted
Date: 2026-12-04

## Context
ADR 0014 lets people sign in only through one generic OIDC identity provider, and anyone that provider authenticates becomes a Principal. Teams without their own identity provider want to sign in with GitHub or another public provider. A public provider authenticates anyone on the internet, so being authenticated can no longer mean being let in.

## Decision
- **Providers.** `AUTH_PROVIDERS` is an ordered list of enabled providers, the first being the primary (default `oidc`, so existing deployments are unchanged). The generic OIDC provider stays; GitHub has its own provider class (configurable base and API URLs, so GitHub Enterprise Server works); any other Socialite driver (built-in or a SocialiteProviders package) is enabled by its name plus a `services.<name>` config entry. Routes are `/auth/{provider}/redirect` and `/auth/{provider}/callback`; an unknown or disabled provider answers 404. `/auth/oidc/callback`, the redirect URI already registered with identity providers, keeps working.
- **Identities.** A Principal has one or more identities: provider, subject (unique per provider), username, email, whether the provider asserted the email is verified, the refresh token (per identity), and for OIDC whether the Admin group was in the claims. Existing Principals are migrated to an `oidc` identity.
- **Linking by verified email.** At the callback an identity is matched by (provider, subject). A new identity whose email the provider asserts is verified is linked to the Principal that already holds that verified email; otherwise a new Principal is created. Only OIDC `email_verified: true`, GitHub's verified primary email and Google's `email_verified` count as verified. Drivers that cannot say so never link and never match an email allowlist entry. Usernames stay unique: a new Principal from a non-primary provider whose username is taken gets `provider:username`.
- **Allowlist, deny by default.** A person may sign in only when one of their identities matches an allowlist entry: an email entry matches a verified email (case-insensitive); a username entry matches a username, either qualified (`github:alice`, that provider only) or plain (`alice`, the primary provider only). An empty allowlist lets nobody in. Entries are system-wide Records (audited, versioned, tombstoned) managed by Admins at `/api/settings/allowlist` and on the Settings page. `AUTH_ALLOWLIST` and `AUTH_ADMINS` (comma lists) in the environment always apply too and are shown read-only, so there is always a break-glass Admin and nothing needs seeding. A refused sign-in creates and changes nothing.
- **Admin.** A Principal is an Admin when a matching entry has the Admin flag, or (for an OIDC identity only) the identity provider's Admin group is in its claims.
- **Recheck.** The 15-minute recheck from ADR 0014 (once per Principal, browser sessions and bearer tokens alike) refreshes every identity that holds a refresh token, then re-evaluates the allowlist and the Admin flag. A refusal by the identity provider or removal from the allowlist ends the sessions and revokes the Principal's Passport tokens and the Agent tokens they issued. Providers without refresh tokens (GitHub) are rechecked against the allowlist only. Agents are never on the allowlist; their issuer's refusal revokes their tokens.

## Consequences
- Linking trusts each provider's claim that an email is verified. A provider that verifies carelessly, or lets an address be reused after its owner leaves, lets whoever controls the address take over the Principal holding it. Only providers whose verification we know are trusted to link, and the allowlist still has to admit the identity.
- Plain username entries match only the primary provider, because a public provider lets anyone register any free username. Use a qualified entry or an email for other providers.
- Upgrading needs `AUTH_ALLOWLIST` or `AUTH_ADMINS` set before people can sign in, Admin group members included.
- Someone signed in through GitHub only keeps access until the next recheck after their allowlist entry goes; GitHub itself is never asked again.
- Partially supersedes ADR 0014: browser sign-in is no longer OIDC only, and admission no longer follows from authentication.

## Supersedes
ADR 0014, partially (browser sign-in providers, admission and Admin)
