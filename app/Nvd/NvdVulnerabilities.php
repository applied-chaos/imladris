<?php

declare(strict_types=1);

namespace App\Nvd;

use App\Models\Principal;
use App\ReferenceData\ExternalId;
use App\ReferenceData\NewReference;
use App\ReferenceData\ReferenceAttributes;
use App\ReferenceData\ReferenceItem;
use App\ReferenceData\ReferenceItems;
use App\ReferenceData\ReferencePatch;
use App\ReferenceData\RefKind;
use App\Stix\Ids;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The one way a CVE id becomes a Vulnerability item (ADR 0035): Reference Data, then the Mirror, then one CVE API request.
 * NVD writes only its own keys; KEV's stay as they are.
 */
final class NvdVulnerabilities
{
    /** The attribute keys NVD owns. */
    public const array KEYS = ['description', 'cvss_score', 'cvss_vector', 'cvss_version', 'cwe', 'published', 'last_modified', 'vuln_status', 'cpes'];

    public function __construct(
        private readonly ReferenceItems $items,
        private readonly NvdMirror $mirror,
        private readonly NvdClient $client,
    ) {}

    public static function isCve(string $value): bool
    {
        return preg_match(ExternalId::CVE, strtoupper(trim($value))) === 1;
    }

    /** Resolves `$ref` first when it is a CVE id; anything else is left to the caller's own lookup. */
    public function ensureIfCve(string $ref, Principal $author, string $field): void
    {
        if (self::isCve($ref)) {
            $this->ensure([$ref], $author, $field);
        }
    }

    /**
     * @param  list<string>  $cveIds
     * @param  string|null  $field  the field a refusal names; null names `cves.N` for the Nth id
     * @return array<string, ReferenceItem> by upper-case CVE id
     *
     * @throws ValidationException
     */
    public function ensure(array $cveIds, Principal $author, ?string $field = null): array
    {
        $wanted = [];
        $errors = [];
        foreach ($cveIds as $index => $id) {
            $key = $field ?? "cves.{$index}";
            $cve = strtoupper(trim($id));
            if (! self::isCve($cve)) {
                $errors[$key] = ["{$id} is not a CVE id such as CVE-2020-0796."];
            } else {
                $wanted[$cve] = $key;
            }
        }

        $found = ReferenceItem::query()->where('kind', RefKind::Vulnerability)->whereIn('external_id', array_keys($wanted))->get()->keyBy('external_id');
        $out = [];
        foreach ($wanted as $cve => $key) {
            $item = $found->get($cve);
            if ($item instanceof ReferenceItem) {
                $out[$cve] = $this->completed($item, $author);

                continue;
            }
            try {
                $out[$cve] = $this->create($cve, $author);
            } catch (CveRefused $refused) {
                $errors[$key] = [$refused->getMessage()];
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /** An item that lacks the NVD keys (a KEV one) gains them from the Mirror when it holds the CVE; it never calls out and never fails. */
    private function completed(ReferenceItem $item, Principal $author): ReferenceItem
    {
        if (array_key_exists('vuln_status', $item->details) || $item->external_id === null) {
            return $item;
        }
        $entry = $this->mirror->find($item->external_id);

        return $entry === null || $entry->rejected() ? $item : $this->merge($item, $entry->data, $author);
    }

    /** @throws CveRefused */
    private function create(string $cve, Principal $author): ReferenceItem
    {
        $entry = $this->mirror->find($cve);
        if ($entry === null) {
            $entry = $this->fromApi($cve);
        }
        if ($entry->rejected()) {
            throw new CveRefused("{$cve} is Rejected in NVD.");
        }
        $details = ReferenceAttributes::clean(array_intersect_key($entry->data, array_flip(self::KEYS)));
        $description = is_string($details['description'] ?? null) ? $details['description'] : '';

        try {
            $item = $this->items->create(
                new NewReference(RefKind::Vulnerability, $cve, $cve, $description, $details, Ids::own('vulnerability', $cve)),
                $author,
            );
        } catch (ConflictHttpException) {
            // Created by a concurrent request, or by KEV under another external id spelling.
            return $this->items->find($cve);
        }
        $this->count('created');

        return $item;
    }

    /** @throws CveRefused */
    private function fromApi(string $cve): NvdMirrorEntry
    {
        try {
            $fetched = $this->client->fetch($cve);
        } catch (NvdUnreachable $e) {
            throw new CveRefused("{$cve} is not in the NVD Mirror and NVD could not be reached: {$e->getMessage()}.");
        }
        if ($fetched === null) {
            throw new CveRefused("{$cve} is not known to NVD.");
        }
        $this->mirror->store([$fetched]);

        return $this->mirror->find($cve) ?? throw new CveRefused("{$cve} could not be stored in the NVD Mirror.");
    }

    /**
     * Writes the NVD keys of `$data` onto an item; the description column follows only while it is empty or was NVD's own.
     *
     * @param  array<string, mixed>  $data
     */
    public function merge(ReferenceItem $item, array $data, Principal $author): ReferenceItem
    {
        $nvd = ReferenceAttributes::clean(array_intersect_key($data, array_flip(self::KEYS)));
        $stored = array_intersect_key($item->details, array_flip(self::KEYS));
        $newDescription = is_string($nvd['description'] ?? null) ? $nvd['description'] : null;
        $oldNvdDescription = is_string($stored['description'] ?? null) ? $stored['description'] : null;
        $follows = $newDescription !== null && $newDescription !== $item->description && ($item->description === '' || $item->description === $oldNvdDescription);

        if (ReferenceAttributes::same($nvd, $stored) && ! $follows) {
            return $item;
        }
        // A key NVD no longer sends (a withdrawn CVSS score) must go too, which a patch cannot express.
        $removed = array_diff_key($stored, $nvd);
        if ($removed !== []) {
            $details = array_diff_key($item->details, $removed);
            $item = $item->change($item->version, [
                'details' => [...$details, ...$nvd],
                ...($follows ? ['description' => $newDescription] : []),
            ], $author);
        } else {
            $item = $this->items->change($item, $item->version, new ReferencePatch(null, $follows ? $newDescription : null, $nvd), $author);
        }
        $this->count('updated');

        return $item;
    }

    private function count(string $column): void
    {
        DB::table('nvd_item_totals')->where('id', 1)->increment($column);
    }
}
