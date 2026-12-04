<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\SettingsData;
use App\Data\StaleSettings;
use App\Http\Requests\UpdateSettingsRequest;
use App\Records\Pap;
use App\Records\StaleRecord;
use App\Records\Tlp;
use App\Settings\SystemSettings;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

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
    #[Response(409, 'Stale version; the body carries the current settings', type: 'StaleSettings')]
    public function update(UpdateSettingsRequest $request): SettingsData|JsonResponse
    {
        $principal = $this->principal($request);
        if (! $principal->is_admin) {
            throw new AccessDeniedHttpException('Requires an Admin');
        }
        $changes = array_filter([
            'default_tlp' => $request->enum('default_tlp', Tlp::class),
            'default_pap' => $request->enum('default_pap', Pap::class),
        ]);

        try {
            $settings = SystemSettings::current()->change($request->integer('version'), $changes, $principal);
        } catch (StaleRecord $stale) {
            $current = $stale->current;
            assert($current instanceof SystemSettings);

            return response()->json(new StaleSettings($stale->getMessage(), SettingsData::fromSettings($current)), 409);
        }

        return SettingsData::fromSettings($settings);
    }
}
