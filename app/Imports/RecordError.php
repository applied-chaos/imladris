<?php

declare(strict_types=1);

namespace App\Imports;

use RuntimeException;

/** One bundle record cannot be applied; the message becomes a problem naming that record. */
final class RecordError extends RuntimeException {}
