<?php

declare(strict_types=1);

namespace App\Entities;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The kind of name an Entity Identifier is (ADR 0047). `normalise` is the one place a value is made comparable. */
#[TypeScript]
enum IdentifierNamespace: string
{
    case Hostname = 'hostname';
    case Fqdn = 'fqdn';
    case Ip = 'ip';
    case Mac = 'mac';
    case AwsInstanceId = 'aws_instance_id';
    case Username = 'username';
    case Email = 'email';

    /** The comparable form of `$value`, or null when it is not valid in this namespace. */
    public function normalise(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        return match ($this) {
            self::Ip => self::canonicalIp($value),
            self::Hostname, self::Fqdn, self::Mac, self::Email => strtolower($value),
            self::AwsInstanceId, self::Username => $value,
        };
    }

    private static function canonicalIp(string $value): ?string
    {
        $packed = filter_var($value, FILTER_VALIDATE_IP) === false ? false : inet_pton($value);
        $text = $packed === false ? false : inet_ntop($packed);

        return $text === false ? null : $text;
    }
}
