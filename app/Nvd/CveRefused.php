<?php

declare(strict_types=1);

namespace App\Nvd;

use RuntimeException;

/** A CVE that cannot become a Vulnerability item; the message goes to the field that named it. */
final class CveRefused extends RuntimeException {}
