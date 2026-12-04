<?php

declare(strict_types=1);

namespace App\Auth;

use RuntimeException;

/** Authenticated by the provider, but no allowlist entry lets this person in. */
final class NotAllowed extends RuntimeException {}
