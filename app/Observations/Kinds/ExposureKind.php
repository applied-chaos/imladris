<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\Kind;
use App\ReferenceData\ExternalId;
use App\ReferenceData\ReferenceItem;
use App\ReferenceData\RefKind;
use Illuminate\Validation\ValidationException;

final class ExposureKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'target' => ['required', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'vulnerability' => ['nullable', 'string', 'regex:'.ExternalId::CVE],
            'weakness' => ['nullable', 'string', 'max:5000'],
            'status' => ['nullable', 'in:suspected,confirmed,exploited,remediated'],
            'confidence' => ['nullable', 'integer', 'between:0,100'],
        ];
    }

    public function references(): array
    {
        return ['target' => ReferenceField::to(Kind::Host, Kind::Service, Kind::Software)];
    }

    public function prepare(array $attributes): array
    {
        $attributes = parent::prepare($attributes);
        if (is_string($attributes['vulnerability'] ?? null)) {
            $attributes['vulnerability'] = strtoupper($attributes['vulnerability']);
        }

        return $attributes;
    }

    public function normalise(array $valid): array
    {
        return [
            'vulnerability' => self::optionalText($valid['vulnerability'] ?? null),
            'weakness' => self::text($valid['weakness'] ?? null),
            'status' => self::optionalText($valid['status'] ?? null) ?? 'suspected',
            'confidence' => self::optionalInt($valid['confidence'] ?? null),
        ];
    }

    public function check(array $details, array $refs): void
    {
        $vulnerability = self::optionalText($details['vulnerability'] ?? null);
        if (($vulnerability !== null) === (self::text($details['weakness'] ?? null) !== '')) {
            throw ValidationException::withMessages(['vulnerability' => ['Give either a Vulnerability or a described weakness, not both.']]);
        }
        if ($vulnerability !== null && ! ReferenceItem::query()->where('kind', RefKind::Vulnerability)->where('external_id', $vulnerability)->exists()) {
            throw ValidationException::withMessages(['vulnerability' => ["{$vulnerability} is not in Reference Data; describe the weakness instead."]]);
        }
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        $what = self::optionalText($details['vulnerability'] ?? null)
            ?? 'weakness:'.mb_strtolower(implode(' ', preg_split('/\s+/', self::text($details['weakness'] ?? null)) ?: []));

        return ($targetId ?? '-')."|{$what}";
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        $what = self::optionalText($details['vulnerability'] ?? null) ?? self::text($details['weakness'] ?? null);
        $what = mb_strlen($what) <= 80 ? $what : mb_substr($what, 0, 79).'…';

        return "{$what} on {$targetCode}";
    }
}
