<?php

declare(strict_types=1);

namespace App\Entities;

use App\Revisions\Revision;

/**
 * @extends Revision<EntityPayload>
 */
final class EntityRevision extends Revision
{
    protected $table = 'entity_revisions';

    public static function payloadClass(): string
    {
        return EntityPayload::class;
    }
}
