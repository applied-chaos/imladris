<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\Principal;
use App\Models\PrincipalKind;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class SyncPrincipal
{
    /**
     * @throws InvalidIdentity when the username already belongs to a different identity
     */
    public function __invoke(Claims $claims): Principal
    {
        $principal = Principal::query()
            ->where('issuer', $claims->issuer)
            ->where('subject', $claims->subject)
            ->first() ?? new Principal([
                'kind' => PrincipalKind::Human,
                'issuer' => $claims->issuer,
                'subject' => $claims->subject,
            ]);

        $principal->fill([
            'username' => $claims->username,
            'display_name' => $claims->displayName,
            'is_admin' => $claims->isAdmin,
        ]);

        try {
            DB::transaction(static fn () => $principal->save());
        } catch (UniqueConstraintViolationException $e) {
            throw new InvalidIdentity('That username belongs to a different identity.', previous: $e);
        }

        return $principal;
    }
}
