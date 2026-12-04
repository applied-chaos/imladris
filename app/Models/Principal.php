<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PrincipalFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * @property string $id
 * @property PrincipalKind $kind
 * @property string|null $issuer
 * @property string|null $subject
 * @property string $username
 * @property string $display_name
 * @property bool $is_admin
 */
final class Principal extends Authenticatable implements OAuthenticatable
{
    /** @use HasFactory<PrincipalFactory> */
    use HasApiTokens, HasFactory, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind' => PrincipalKind::class,
            'is_admin' => 'boolean',
        ];
    }
}
