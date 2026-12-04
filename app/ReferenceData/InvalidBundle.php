<?php

declare(strict_types=1);

namespace App\ReferenceData;

use RuntimeException;

/** The upload is not a STIX 2.1 bundle; retrying cannot help. */
final class InvalidBundle extends RuntimeException {}
