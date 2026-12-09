<?php

declare(strict_types=1);

namespace App\Actions;

use App\Revisions\Revision;

/**
 * @extends Revision<ActionPayload>
 */
final class ActionRevision extends Revision
{
    protected $table = 'action_revisions';

    public static function payloadClass(): string
    {
        return ActionPayload::class;
    }
}
