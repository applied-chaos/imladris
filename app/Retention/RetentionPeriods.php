<?php

declare(strict_types=1);

namespace App\Retention;

use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\StaleRecord;
use App\Settings\SystemSettings;
use Illuminate\Support\Facades\Date;

final class RetentionPeriods
{
    public function live(Incident $incident): ?RetentionPeriod
    {
        return RetentionPeriod::query()->where('incident_id', $incident->id)->with('author')->first();
    }

    /** Called inside the closing transaction; `$years` null means the system default. */
    public function start(Incident $incident, ?RetentionYears $years, Principal $lead): RetentionPeriod
    {
        $years ??= $this->defaultYears();
        $closedAt = Date::now()->toImmutable();

        return RetentionPeriod::query()->create([
            'incident_id' => $incident->id,
            'years' => $years,
            'closed_at' => $closedAt,
            'expires_at' => $years->expiresFrom($closedAt),
            'author_id' => $lead->id,
        ]);
    }

    /**
     * An Admin's change for one Incident; the audit row names the Admin, `author_id` stays the Lead who closed it.
     *
     * @throws StaleRecord
     */
    public function change(RetentionPeriod $period, int $version, RetentionYears $years, Principal $admin): RetentionPeriod
    {
        return $period->changeAs($admin, $version, ['years' => $years, 'expires_at' => $years->expiresFrom($period->closed_at)]);
    }

    /** Reopening ends the period; closing again starts a new one. */
    public function end(Incident $incident, Principal $lead): void
    {
        $period = RetentionPeriod::query()->where('incident_id', $incident->id)->first();
        $period?->tombstone($period->version, $lead);
    }

    public function defaultYears(): RetentionYears
    {
        return RetentionYears::from(SystemSettings::current()->default_retention_years);
    }

    public function setDefault(RetentionYears $years, Principal $admin): void
    {
        $settings = SystemSettings::current();
        $settings->change($settings->version, ['default_retention_years' => $years->value], $admin);
    }
}
