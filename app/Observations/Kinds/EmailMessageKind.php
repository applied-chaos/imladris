<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\Kind;
use Illuminate\Validation\ValidationException;

final class EmailMessageKind extends KindDefinition
{
    private const string CODE = '/^[A-Z]{2}-\d+$/';

    public function rules(): array
    {
        $address = ['nullable', 'array'];

        return [
            'from' => ['nullable', 'string', 'regex:'.self::CODE],
            'sender' => ['nullable', 'string', 'regex:'.self::CODE],
            'to' => $address,
            'to.*' => ['string', 'regex:'.self::CODE],
            'cc' => $address,
            'cc.*' => ['string', 'regex:'.self::CODE],
            'bcc' => $address,
            'bcc.*' => ['string', 'regex:'.self::CODE],
            'attachments' => $address,
            'attachments.*' => ['string', 'regex:'.self::CODE],
            'message_id' => ['nullable', 'string', 'max:998'],
            'subject' => ['nullable', 'string', 'max:998'],
            'date' => ['nullable', 'date', 'regex:'.self::OFFSET],
            'received_lines' => ['nullable', 'array', 'max:100'],
            'received_lines.*' => ['string', 'max:2000'],
        ];
    }

    public function references(): array
    {
        $address = ReferenceField::to(Kind::EmailAddress);
        $recipients = ReferenceField::listOf(Kind::EmailAddress);

        return [
            'from' => $address,
            'sender' => $address,
            'to' => $recipients,
            'cc' => $recipients,
            'bcc' => $recipients,
            'attachments' => ReferenceField::listOf(Kind::File),
        ];
    }

    public function normalise(array $valid): array
    {
        return [
            'message_id' => self::messageId($valid['message_id'] ?? null),
            'subject' => self::optionalText($valid['subject'] ?? null),
            'date' => self::instant($valid['date'] ?? null),
            'received_lines' => self::strings($valid['received_lines'] ?? null),
        ];
    }

    public function check(array $details, array $refs): void
    {
        if (self::messageId($details['message_id'] ?? null) === null && ($refs['from'] ?? null) === null) {
            throw ValidationException::withMessages(['from' => ['An Email Message needs a from address or a message_id.']]);
        }
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return $this->keyWith($details, $hostId, $targetId, []);
    }

    public function keyWith(array $details, ?string $hostId, ?string $targetId, array $references): string
    {
        $messageId = self::messageId($details['message_id'] ?? null);
        if ($messageId !== null) {
            return "id|{$messageId}";
        }
        $to = $references['to'] ?? [];
        $to = is_array($to) ? $to : [];
        sort($to);

        return 'hash|'.hash('sha256', json_encode([$references['from'] ?? null, $to, $details['date'] ?? null, $details['subject'] ?? null], JSON_THROW_ON_ERROR));
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return $this->displayWith($details, $hostCode, $targetCode, []);
    }

    public function displayWith(array $details, ?string $hostCode, ?string $targetCode, array $references): string
    {
        $text = self::optionalText($details['subject'] ?? null) ?? self::messageId($details['message_id'] ?? null) ?? 'Message from '.(is_string($references['from'] ?? null) ? $references['from'] : '?');

        return mb_strlen($text) <= 255 ? $text : mb_substr($text, 0, 254).'…';
    }

    /** Angle brackets are delivery syntax, not part of the identifier. */
    private static function messageId(mixed $value): ?string
    {
        $id = is_string($value) ? mb_strtolower(trim(trim($value), '<>')) : '';

        return $id === '' ? null : $id;
    }
}
