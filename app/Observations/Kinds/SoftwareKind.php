<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

/** A product at one version (ADR 0028), not an installation of it. The version is `product_version` because `version` is the PATCH concurrency token. */
final class SoftwareKind extends KindDefinition
{
    /** CPE 2.3 formatted string: `cpe:2.3:` then part and ten more components, `\:` escaping a colon inside one. */
    private const string CPE = '/^cpe:2\.3:[aho*-](?::(?:\\\\.|[^:\\\\\s])+){10}$/i';

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'product_version' => ['nullable', 'string', 'max:255'],
            'cpe' => ['nullable', 'string', 'max:500', 'regex:'.self::CPE],
            'swid' => ['nullable', 'string', 'max:500'],
            'languages' => ['nullable', 'array'],
            'languages.*' => ['string', 'max:64'],
        ];
    }

    public function messages(): array
    {
        return ['cpe.regex' => 'The cpe must be a CPE 2.3 formatted string, for example cpe:2.3:a:openbsd:openssh:9.2:*:*:*:*:*:*:*.'];
    }

    public function normalise(array $valid): array
    {
        $languages = is_array($valid['languages'] ?? null) ? array_filter($valid['languages'], is_string(...)) : [];
        $cpe = self::optionalText($valid['cpe'] ?? null);

        return [
            'name' => self::text($valid['name'] ?? null),
            'vendor' => self::text($valid['vendor'] ?? null),
            'product_version' => self::text($valid['product_version'] ?? null),
            'cpe' => $cpe === null ? '' : mb_strtolower($cpe),
            'swid' => self::text($valid['swid'] ?? null),
            'languages' => array_values(array_unique($languages)),
        ];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        $cpe = self::text($details['cpe'] ?? null);
        if ($cpe !== '') {
            return mb_strtolower($cpe);
        }

        return implode('|', array_map(
            fn (string $field): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', self::text($details[$field] ?? null)))),
            ['vendor', 'name', 'product_version'],
        ));
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return trim(self::text($details['name'] ?? null).' '.self::text($details['product_version'] ?? null));
    }
}
