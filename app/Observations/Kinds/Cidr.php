<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

/** CIDR ranges and addresses in canonical text form. */
final class Cidr
{
    public static function address(string $value): ?string
    {
        if (filter_var($value, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $binary = inet_pton($value);
        $text = $binary === false ? false : inet_ntop($binary);

        return $text === false ? null : $text;
    }

    /** Host bits are cleared: 10.1.2.3/8 becomes 10.0.0.0/8; a bare address is a single-address range. */
    public static function network(string $value): ?string
    {
        $parts = explode('/', $value, 2);
        $address = $parts[0];
        $prefix = $parts[1] ?? null;
        $binary = filter_var($address, FILTER_VALIDATE_IP) === false ? false : inet_pton($address);
        if ($binary === false) {
            return null;
        }
        $bits = strlen($binary) * 8;
        if ($prefix !== null && ! ctype_digit($prefix)) {
            return null;
        }
        $length = $prefix === null ? $bits : (int) $prefix;
        if ($length > $bits) {
            return null;
        }

        $masked = '';
        foreach (str_split($binary) as $index => $byte) {
            $keep = max(0, min(8, $length - $index * 8));
            $masked .= chr(ord($byte) & (0xFF << (8 - $keep) & 0xFF));
        }
        $text = inet_ntop($masked);

        return $text === false ? null : "{$text}/{$length}";
    }
}
