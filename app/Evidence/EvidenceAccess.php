<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Models\Principal;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Who may see an item's content. Existence and hash are visible to every member. */
final class EvidenceAccess
{
    /**
     * Live named members of each restricted item; unrestricted items are absent.
     *
     * @param  list<string>  $evidenceIds
     * @return array<string, list<NamedMember>>
     */
    public static function named(array $evidenceIds): array
    {
        $named = [];
        foreach (NamedMember::query()->whereIn('evidence_id', $evidenceIds)->with('principal')->get() as $row) {
            $named[$row->evidence_id][] = $row;
        }

        return $named;
    }

    /**
     * The items among `$evidenceIds` that are restricted and do not name the principal.
     *
     * @param  list<string>  $evidenceIds
     * @return list<string>
     */
    public static function hiddenFrom(Principal $principal, array $evidenceIds): array
    {
        $hidden = [];
        foreach (self::named($evidenceIds) as $evidenceId => $rows) {
            if (! in_array($principal->id, array_map(static fn (NamedMember $m): string => $m->principal_id, $rows), true)) {
                $hidden[] = $evidenceId;
            }
        }

        return $hidden;
    }

    public static function mayRead(Evidence $evidence, Principal $principal): bool
    {
        $named = self::named([$evidence->id])[$evidence->id] ?? null;

        return $named === null || in_array($principal->id, array_map(static fn (NamedMember $m): string => $m->principal_id, $named), true);
    }

    public static function requireRead(Evidence $evidence, Principal $principal): void
    {
        if (! self::mayRead($evidence, $principal)) {
            throw new AccessDeniedHttpException('Restricted Evidence: only named members may see its content');
        }
    }
}
