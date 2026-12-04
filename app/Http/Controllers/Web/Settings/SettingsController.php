<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Settings;

use App\Data\SettingsData;
use App\Http\Access\RequiresAdmin;
use App\Http\Controllers\Controller;
use App\Settings\SystemSettings;
use Inertia\Inertia;
use Inertia\Response;

final class SettingsController extends Controller
{
    #[RequiresAdmin]
    public function __invoke(): Response
    {
        return Inertia::render('Settings/Index', [
            'settings' => SettingsData::fromSettings(SystemSettings::current()),
            'inline_threshold_bytes' => config()->integer('evidence.inline_threshold_bytes'),
        ]);
    }
}
