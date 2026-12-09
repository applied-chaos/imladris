<?php

declare(strict_types=1);

namespace App\Revisions;

use RuntimeException;

/** A write named a Revision other than the head's current one (ADR 0041); `current` is the head as stored now, for the 409 body. */
final class StaleRevision extends RuntimeException
{
    /** @param RevisedRecord<covariant Revision<covariant RevisionPayload>> $current */
    public function __construct(public readonly RevisedRecord $current)
    {
        parent::__construct('This record has a newer Revision than the one you based your change on. Review the current Revision and reapply your change.');
    }
}
