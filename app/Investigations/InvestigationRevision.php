<?php

declare(strict_types=1);

namespace App\Investigations;

use App\Revisions\Revision;

/**
 * @extends Revision<InvestigationPayload>
 */
final class InvestigationRevision extends Revision
{
    protected $table = 'investigation_revisions';

    public static function payloadClass(): string
    {
        return InvestigationPayload::class;
    }
}
