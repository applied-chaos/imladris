<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Evidence\EvidenceItem;
use App\Evidence\Verification;
use App\Incidents\Incident;

/** Registers, uploads and verifies Evidence Items against the fake object store. */
final class Evidence
{
    /** @return array<string, mixed> a registration body for `$bytes` */
    public static function body(string $bytes, string $path = '/var/log/auth.log', ?string $sha256 = null, ?int $size = null): array
    {
        return [
            'source' => 'web-03',
            'original_path' => $path,
            'collector' => 'priya',
            'acquired_at' => '2026-12-08T09:30:00Z',
            'sha256' => $sha256 ?? hash('sha256', $bytes),
            'size' => $size ?? strlen($bytes),
        ];
    }

    /**
     * Register `$bytes`, upload every part the way a client would and complete: the Item is then verifying.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function upload(Api $api, FakeObjectStore $store, Incident $incident, string $bytes, array $overrides = []): EvidenceItem
    {
        $registered = $api->post("/api/v1/incidents/{$incident->reference}/evidence", [...self::body($bytes), ...$overrides])->assertCreated();
        $item = EvidenceItem::query()->findOrFail(Json::string($registered, 'item.id'));
        foreach (Json::rows($registered, 'upload.parts') as $part) {
            assert(is_int($part['number']) && is_int($part['size']));
            $store->putPart((string) $item->upload_id, $part['number'], substr($bytes, ($part['number'] - 1) * (int) $item->part_size, $part['size']));
        }
        $api->post("/api/v1/incidents/{$incident->reference}/evidence/{$item->reference}/complete")->assertOk();

        return $item->refresh();
    }

    /** Run the job the way Horizon would. */
    public static function verify(EvidenceItem|string $item): EvidenceItem
    {
        $id = is_string($item) ? $item : $item->id;
        app(Verification::class)->run($id);

        return EvidenceItem::query()->findOrFail($id);
    }
}
