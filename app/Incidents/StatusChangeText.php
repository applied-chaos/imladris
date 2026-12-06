<?php

declare(strict_types=1);

namespace App\Incidents;

/** The one place the wording of an Incident Status Event is written and read back. */
final class StatusChangeText
{
    private const string PATTERN = '/^Incident status changed from (\w+) to (\w+)(?:: (.*))?$/s';

    public static function compose(IncidentStatus $from, IncidentStatus $to, string $reason): string
    {
        return "Incident status changed from {$from->value} to {$to->value}".($reason === '' ? '' : ": {$reason}");
    }

    public static function title(IncidentStatus $from, IncidentStatus $to): string
    {
        return "Incident status changed from {$from->value} to {$to->value}";
    }

    /** @return array{from: IncidentStatus, to: IncidentStatus, reason: string}|null null when the text is not ours */
    public static function parse(string $description): ?array
    {
        if (preg_match(self::PATTERN, $description, $m) !== 1) {
            return null;
        }
        $from = IncidentStatus::tryFrom($m[1]);
        $to = IncidentStatus::tryFrom($m[2]);

        return $from === null || $to === null ? null : ['from' => $from, 'to' => $to, 'reason' => $m[3] ?? ''];
    }
}
