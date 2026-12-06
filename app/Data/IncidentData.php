<?php

declare(strict_types=1);

namespace App\Data;

use App\Incidents\Incident;
use App\Incidents\IncidentStatus;
use App\Incidents\Role;
use App\Records\Pap;
use App\Records\Tlp;
use App\Retention\RetentionPeriod;
use App\Text\Markdown;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class IncidentData extends Data
{
    public function __construct(
        public string $code,
        public string $title,
        public string $summary,
        public string $summary_html,
        public IncidentStatus $status,
        public Role $your_role,
        public Tlp $default_tlp,
        public Pap $default_pap,
        public int $version,
        public string $created_at,
        public string $last_activity_at,
        public IncidentCounts $counts,
        public ?RetentionData $retention = null,
    ) {}

    public static function fromIncident(Incident $incident, Role $role, ?CarbonInterface $lastActivity, int $members, ?RetentionPeriod $retention = null): self
    {
        return new self(
            $incident->code,
            $incident->title,
            $incident->summary,
            Markdown::toHtml($incident->summary),
            $incident->status,
            $role,
            $incident->default_tlp,
            $incident->default_pap,
            $incident->version,
            $incident->created_at->toIso8601String(),
            ($lastActivity ?? $incident->created_at)->toIso8601String(),
            new IncidentCounts($members),
            $retention === null ? null : RetentionData::of($retention),
        );
    }
}
