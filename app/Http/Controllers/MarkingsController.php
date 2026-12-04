<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\MarkingsData;
use App\Data\StaleMarkings;
use App\Http\Requests\UpdateMarkingsRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Records\Markings;
use App\Records\Pap;
use App\Records\Record;
use App\Records\StaleRecord;
use App\Records\Tlp;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

final class MarkingsController extends Controller
{
    public function __construct(private readonly Markings $markings) {}

    /**
     * Set the TLP and/or PAP of a claim record or Evidence, by its code; send the `version` you read. Analysts and Agents may only make a marking stricter (403 otherwise); a Lead may loosen. Every change is audited.
     */
    #[Response(200, 'The record\'s effective markings', type: 'MarkingsData')]
    #[Response(403, 'Loosening a marking needs a Lead')]
    #[Response(409, 'Stale version; the body carries the current markings', type: 'StaleMarkings')]
    public function update(UpdateMarkingsRequest $request, string $code, string $record): MarkingsData|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $item = $this->markings->find($access->incident, $record);

        try {
            $changed = $this->markings->change($access->incident, $item, $request->integer('version'), $request->enum('tlp', Tlp::class), $request->enum('pap', Pap::class), $principal);
        } catch (StaleRecord $stale) {
            return response()->json(new StaleMarkings($stale->getMessage(), self::view($access->incident, $record, $stale->current)), 409);
        }

        return self::view($access->incident, $record, $changed);
    }

    private static function view(Incident $incident, string $code, Record $record): MarkingsData
    {
        return new MarkingsData($code, Markings::tlp($record, $incident), Markings::pap($record, $incident), $record->version);
    }
}
