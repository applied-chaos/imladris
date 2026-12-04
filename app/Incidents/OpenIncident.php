<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Models\Principal;
use App\Records\Pap;
use App\Records\Tlp;
use App\Settings\SystemSettings;
use Illuminate\Support\Facades\DB;

final class OpenIncident
{
    public function __construct(private readonly Membership $membership) {}

    /**
     * The caller becomes Lead; `$members` are added by username.
     *
     * @param  list<array{username: string, role: Role}>  $members
     */
    public function __invoke(Principal $author, string $title, string $summary, ?Tlp $tlp, ?Pap $pap, array $members): Incident
    {
        return DB::transaction(function () use ($author, $title, $summary, $tlp, $pap, $members): Incident {
            // Locking the settings row serialises code allocation, so codes stay gap-free and roll back with the transaction.
            $settings = SystemSettings::query()->lockForUpdate()->findOrFail(SystemSettings::ID);
            $last = DB::table('incidents')->selectRaw('coalesce(max(substr(code, 5)::int), 0) as n')->value('n');

            $incident = Incident::query()->create([
                'code' => sprintf('INC-%04d', (is_numeric($last) ? (int) $last : 0) + 1),
                'title' => $title,
                'summary' => $summary,
                'status' => IncidentStatus::Open,
                'default_tlp' => $tlp ?? $settings->default_tlp,
                'default_pap' => $pap ?? $settings->default_pap,
                'author_id' => $author->id,
            ]);

            $this->membership->add($incident, $author, $author, Role::Lead);
            foreach ($members as $member) {
                $this->membership->add($incident, $this->membership->humanNamed($member['username']), $author, $member['role']);
            }

            return $incident;
        });
    }
}
