<?php

declare(strict_types=1);

namespace App\Settings;

use App\Records\Pap;
use App\Records\Record;
use App\Records\Tlp;

/**
 * The single row of system-wide settings, seeded by migration.
 *
 * @property Tlp $default_tlp
 * @property Pap $default_pap
 * @property int $default_retention_years
 */
final class SystemSettings extends Record
{
    public const string ID = '0198a4e0-0000-7000-8000-000000005e77';

    protected $table = 'system_settings';

    public static function current(): self
    {
        return self::query()->findOrFail(self::ID);
    }

    protected function auditIncidentId(): ?string
    {
        return null;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'default_tlp' => Tlp::class, 'default_pap' => Pap::class, 'default_retention_years' => 'integer'];
    }
}
