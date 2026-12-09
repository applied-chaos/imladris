<?php

declare(strict_types=1);

namespace App\Reports;

use App\Data\ReportData;
use App\Data\ReportView;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\AuditAction;
use App\Records\AuditEntity;
use App\Records\AuditTrail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Renders reports to their two stored forms and publishes them. The JSON text is `json_encode` of `ReportData` (field order is the
 * class's, list order the builder's), so digests are stable. The `report.publish` Capability is checked by the route.
 * Stateless: safe as a shared instance under Octane.
 */
final class PublishedReports
{
    /** The report as of `$asOf` in both forms, with the digests a Published Report of it would carry. */
    public function render(Principal $viewer, Incident $incident, CarbonImmutable $asOf): ReportView
    {
        $report = ReportBuilder::for($viewer)->build($incident, $asOf);
        $markdown = ReportMarkdown::render($report);

        return new ReportView($report, $markdown, self::digest(self::json($report)), self::digest($markdown));
    }

    /**
     * Publishes the report as of `$asOf`. Publishing the same report again (same Incident, instant and content) returns the first
     * Published Report and writes nothing; a changed Incident gives new content, so a new one.
     *
     * @return array{PublishedReport, bool} the Published Report and whether this call created it
     */
    public function publish(Principal $author, Incident $incident, CarbonImmutable $asOf): array
    {
        $view = $this->render($author, $incident, $asOf);
        $content = self::json($view->report);

        $inserted = DB::transaction(static function () use ($author, $incident, $asOf, $view, $content): bool {
            $created = PublishedReport::query()->insertOrIgnore([
                'id' => $id = (string) Str::uuid7(),
                'incident_id' => $incident->id,
                'as_of' => $asOf,
                'content' => $content,
                'markdown' => $view->markdown,
                'digest' => $view->digest,
                'markdown_digest' => $view->markdown_digest,
                'author_id' => $author->id,
                'published_at' => Date::now(),
            ]) === 1;
            $created && AuditTrail::append(AuditEntity::PublishedReports, $id, AuditAction::Created, $author->id, null, [
                'incident_id' => $incident->id,
                'as_of' => $view->report->as_of,
                'digest' => $view->digest,
                'markdown_digest' => $view->markdown_digest,
            ]);

            return $created;
        });
        $report = PublishedReport::query()->where('incident_id', $incident->id)->where('digest', $view->digest)->firstOrFail();

        return [$report, $inserted];
    }

    public static function decode(PublishedReport $report): ReportData
    {
        return ReportData::from(json_decode($report->content, true, flags: JSON_THROW_ON_ERROR));
    }

    private static function json(ReportData $report): string
    {
        return json_encode($report->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function digest(string $text): string
    {
        return hash('sha256', $text);
    }
}
