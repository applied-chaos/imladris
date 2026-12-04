<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\SettingsData;
use App\Data\StaleSettings;
use App\Http\Access\RequiresAdmin;
use App\Http\Requests\UpdateSettingsRequest;
use App\Records\Pap;
use App\Records\Tlp;
use App\Settings\SystemSettings;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;

final class SettingsController extends Controller
{
    /**
     * System settings, including the default TLP and PAP given to new Incidents.
     */
    #[Response(200, 'The settings', type: 'SettingsData')]
    public function show(Request $request): SettingsData
    {
        $this->principal($request);

        return SettingsData::fromSettings(SystemSettings::current());
    }

    /**
     * Change system settings (Admin only). Send the `version` you read.
     */
    #[Response(200, 'The updated settings', type: 'SettingsData')]
    #[Response(409, 'Stale version; the body carries the current settings', type: StaleSettings::class)]
    #[Response(403, 'Requires an Admin')]
    #[RequiresAdmin]
    public function update(UpdateSettingsRequest $request): SettingsData
    {
        $principal = $this->principal($request);
        $changes = array_filter([
            'default_tlp' => $request->enum('default_tlp', Tlp::class),
            'default_pap' => $request->enum('default_pap', Pap::class),
        ]);

        $settings = SystemSettings::current()->change($request->integer('version'), $changes, $principal);

        return SettingsData::fromSettings($settings);
    }
}
