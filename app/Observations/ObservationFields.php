<?php

declare(strict_types=1);

namespace App\Observations;

/** Every attribute an Observation of any kind can take, loosely typed for the request; each kind's own rules then judge them. */
final class ObservationFields
{
    private const STRINGS = [
        'name', 'os', 'host_type', 'first_seen', 'last_seen', 'address', 'cidr', 'protocol', 'product', 'product_version', 'host',
        'path', 'sha256', 'sha1', 'md5', 'account_type', 'login', 'identity_class', 'target', 'vulnerability', 'weakness', 'status',
        'vendor', 'cpe', 'swid', 'software',
    ];

    private const INTEGERS = ['port', 'size_bytes', 'confidence'];

    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        $rules = [];
        foreach (self::STRINGS as $field) {
            $rules[$field] = ['sometimes', 'nullable', 'string', 'max:5000'];
        }
        foreach (self::INTEGERS as $field) {
            $rules[$field] = ['sometimes', 'nullable', 'integer'];
        }
        $rules['threat_actor_types'] = ['sometimes', 'nullable', 'array'];
        $rules['threat_actor_types.*'] = ['string'];
        $rules['languages'] = ['sometimes', 'nullable', 'array'];
        $rules['languages.*'] = ['string'];

        return $rules;
    }
}
