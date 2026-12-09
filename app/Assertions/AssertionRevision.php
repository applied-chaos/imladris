<?php

declare(strict_types=1);

namespace App\Assertions;

use App\Revisions\Revision;

/**
 * @extends Revision<AssertionPayload>
 */
final class AssertionRevision extends Revision
{
    protected $table = 'assertion_revisions';

    public static function payloadClass(): string
    {
        return AssertionPayload::class;
    }
}
