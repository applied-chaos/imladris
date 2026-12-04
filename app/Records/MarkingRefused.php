<?php

declare(strict_types=1);

namespace App\Records;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** ADR 0019: Analysts and Agents may only make a marking stricter. */
final class MarkingRefused extends AccessDeniedHttpException {}
