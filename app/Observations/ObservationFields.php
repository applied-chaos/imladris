<?php

declare(strict_types=1);

namespace App\Observations;

/** Every attribute an Observation of any kind can take, loosely typed for the request; each kind's own rules then judge them. */
final class ObservationFields
{
    private const STRINGS = [
        'name', 'os', 'host_type', 'first_seen', 'last_seen', 'address', 'cidr', 'protocol', 'product', 'product_version', 'host',
        'path', 'sha256', 'sha1', 'md5', 'account_type', 'login', 'identity_class', 'target', 'vulnerability', 'weakness', 'status', 'rir',
        'user_id', 'display_name', 'account_created', 'account_last_login', 'ctime', 'mtime', 'atime', 'mime_type', 'imphash',
        'compile_time', 'signer', 'serial_number', 'subject', 'issuer', 'not_before', 'not_after',
        'key', 'value', 'value_name', 'value_data', 'data_type', 'modified_time', 'src', 'dst', 'start', 'end',
        'message_id', 'date', 'from', 'sender',
        'vendor', 'cpe', 'swid', 'software',
        'image', 'user', 'parent', 'process', 'process_guid', 'created_time', 'command_line', 'cwd', 'integrity_level',
    ];

    private const BOOLEANS = ['is_privileged', 'is_service_account'];

    private const LISTS = ['threat_actor_types', 'infrastructure_types', 'mac_addresses', 'subject_alternative_names', 'protocols', 'received_lines', 'to', 'cc', 'bcc', 'attachments', 'languages'];

    private const INTEGERS = ['port', 'size_bytes', 'confidence', 'number', 'src_port', 'dst_port', 'bytes_out', 'bytes_in', 'packets', 'pid'];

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
        foreach (self::BOOLEANS as $field) {
            $rules[$field] = ['sometimes', 'nullable', 'boolean'];
        }
        foreach (self::LISTS as $field) {
            $rules[$field] = ['sometimes', 'nullable', 'array'];
            $rules["{$field}.*"] = ['string'];
        }

        return $rules;
    }
}
