<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class X509CertificateKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'sha256' => ['required', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
            'sha1' => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{40}$/'],
            'serial_number' => ['nullable', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:1000'],
            'issuer' => ['nullable', 'string', 'max:1000'],
            'not_before' => ['nullable', 'date', 'regex:'.self::OFFSET],
            'not_after' => ['nullable', 'date', 'regex:'.self::OFFSET],
            'subject_alternative_names' => ['nullable', 'array'],
            'subject_alternative_names.*' => ['string', 'max:1000'],
        ];
    }

    public function normalise(array $valid): array
    {
        return [
            'sha256' => self::lowerHex($valid['sha256'] ?? null) ?? '',
            'sha1' => self::lowerHex($valid['sha1'] ?? null),
            'serial_number' => self::optionalText($valid['serial_number'] ?? null),
            'subject' => self::optionalText($valid['subject'] ?? null),
            'issuer' => self::optionalText($valid['issuer'] ?? null),
            'not_before' => self::instant($valid['not_before'] ?? null),
            'not_after' => self::instant($valid['not_after'] ?? null),
            'subject_alternative_names' => self::strings($valid['subject_alternative_names'] ?? null),
        ];
    }

    public function check(array $details, array $refs): void
    {
        $from = $details['not_before'] ?? null;
        $to = $details['not_after'] ?? null;
        if (is_string($from) && is_string($to) && CarbonImmutable::parse($to)->lt(CarbonImmutable::parse($from))) {
            throw ValidationException::withMessages(['not_after' => ['A certificate cannot expire before it becomes valid.']]);
        }
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return self::text($details['sha256'] ?? null);
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::optionalText($details['subject'] ?? null) ?? self::text($details['sha256'] ?? null);
    }
}
