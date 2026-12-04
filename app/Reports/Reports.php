<?php

declare(strict_types=1);

namespace App\Reports;

use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Codes;
use App\Records\StaleRecord;
use App\Records\Tlp;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Generating Incident Reports and approving them (GLOSSARY: Incident Report). */
final class Reports
{
    public function __construct(private readonly ReportBuilder $builder) {}

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $code): IncidentReport
    {
        return IncidentReport::query()->with(['author', 'approver'])->where('incident_id', $incident->id)->where('code', $code)->first()
            ?? throw new NotFoundHttpException('Report not found');
    }

    /** A draft reflecting the Incident as it stands; earlier Reports stay as they were. */
    public function generate(Incident $incident, Principal $author, ?Tlp $ceiling = null): IncidentReport
    {
        return DB::transaction(function () use ($incident, $author, $ceiling): IncidentReport {
            $code = Codes::next($incident, 'RP', 'incident_reports');
            $report = IncidentReport::query()->create([
                'incident_id' => $incident->id,
                'code' => $code,
                'status' => ReportStatus::Draft,
                'content' => $this->builder->build($incident, $ceiling)->toArray(),
                'author_id' => $author->id,
            ]);

            return $report->load(['author', 'approver']);
        });
    }

    /**
     * Approving an approved Report changes nothing, so a retry is safe whatever version it carries.
     *
     * @throws StaleRecord
     */
    public function approve(IncidentReport $report, int $version, Principal $lead): IncidentReport
    {
        return DB::transaction(function () use ($report, $version, $lead): IncidentReport {
            $stored = IncidentReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            if ($stored->status === ReportStatus::Approved) {
                return $stored->load(['author', 'approver']);
            }

            return $stored->change($version, ['status' => ReportStatus::Approved, 'approved_by_id' => $lead->id, 'approved_at' => Date::now()], $lead)
                ->load(['author', 'approver']);
        });
    }
}
