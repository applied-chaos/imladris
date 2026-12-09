<?php

declare(strict_types=1);

namespace App\Auth;

use RuntimeException;

/** The message is shown to the person who was refused, so it says what the identity provider has to report. */
final class MfaRequired extends RuntimeException {}
