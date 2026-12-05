<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\Kind;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class NetworkTrafficKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'src' => ['nullable', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'dst' => ['required', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'process' => ['nullable', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'src_port' => ['nullable', 'integer', 'between:0,65535'],
            'dst_port' => ['nullable', 'integer', 'between:0,65535'],
            'protocols' => ['required', 'array', 'min:1'],
            'protocols.*' => ['string', 'regex:/^[A-Za-z0-9][A-Za-z0-9_-]{0,31}$/'],
            'start' => ['required', 'date', 'regex:'.self::OFFSET],
            'end' => ['nullable', 'date', 'regex:'.self::OFFSET],
            'bytes_out' => ['nullable', 'integer', 'min:0'],
            'bytes_in' => ['nullable', 'integer', 'min:0'],
            'packets' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function references(): array
    {
        return [
            'src' => ReferenceField::to(Kind::IpAddress, Kind::DomainName),
            'dst' => ReferenceField::to(Kind::IpAddress, Kind::DomainName),
            'process' => ReferenceField::to(Kind::Process),
        ];
    }

    public function normalise(array $valid): array
    {
        return [
            'src_port' => self::optionalInt($valid['src_port'] ?? null),
            'dst_port' => self::optionalInt($valid['dst_port'] ?? null),
            'protocols' => array_values(array_unique(array_map(strtolower(...), self::strings($valid['protocols'] ?? null)))),
            'start' => self::instant($valid['start'] ?? null),
            'end' => self::instant($valid['end'] ?? null),
            'bytes_out' => self::optionalInt($valid['bytes_out'] ?? null),
            'bytes_in' => self::optionalInt($valid['bytes_in'] ?? null),
            'packets' => self::optionalInt($valid['packets'] ?? null),
        ];
    }

    public function check(array $details, array $refs): void
    {
        $start = $details['start'] ?? null;
        $end = $details['end'] ?? null;
        if (is_string($start) && is_string($end) && CarbonImmutable::parse($end)->lt(CarbonImmutable::parse($start))) {
            throw ValidationException::withMessages(['end' => ['A flow cannot end before it starts.']]);
        }
        if ($refs['src'] !== null && $refs['src'] === $refs['dst']) {
            throw ValidationException::withMessages(['dst' => ['The source and destination are the same record.']]);
        }
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return $this->keyWith($details, $hostId, $targetId, []);
    }

    public function keyWith(array $details, ?string $hostId, ?string $targetId, array $references): string
    {
        $protocols = is_array($details['protocols'] ?? null) ? implode(',', array_filter($details['protocols'], is_string(...))) : '';
        $port = is_int($details['dst_port'] ?? null) ? (string) $details['dst_port'] : '';

        return implode('|', [self::ref($references['src'] ?? null), self::ref($references['dst'] ?? null), $port, $protocols, self::text($details['start'] ?? null)]);
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return $this->displayWith($details, $hostCode, $targetCode, []);
    }

    public function displayWith(array $details, ?string $hostCode, ?string $targetCode, array $references): string
    {
        $port = is_int($details['dst_port'] ?? null) ? ':'.$details['dst_port'] : '';
        $protocols = is_array($details['protocols'] ?? null) ? implode('/', array_filter($details['protocols'], is_string(...))) : '';
        $from = self::ref($references['src'] ?? null);

        return ($from === '' ? '' : "{$from} → ").self::ref($references['dst'] ?? null).$port.($protocols === '' ? '' : " {$protocols}");
    }

    private static function ref(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
