<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Pap;
use App\Records\Tlp;
use App\Settings\SystemSettings;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class SettingsData extends Data
{
    public function __construct(public Tlp $default_tlp, public Pap $default_pap, public int $version) {}

    public static function fromSettings(SystemSettings $settings): self
    {
        return new self($settings->default_tlp, $settings->default_pap, $settings->version);
    }
}
