<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Http\CodedConflict;
use App\Models\Principal;
use App\Records\StaleRecord;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Every way of adding or changing an item outside the bundle import. */
final class ReferenceItems
{
    /** Finds by REF- code, ATT&CK id or CVE id. */
    public function find(string $ref): ReferenceItem
    {
        return ReferenceItem::query()
            ->where(fn ($q) => $q->where('code', $ref)->orWhere('external_id', strtoupper($ref)))
            ->first() ?? throw new NotFoundHttpException('Reference Data not found');
    }

    /** @throws ConflictHttpException */
    public function create(NewReference $new, Principal $author): ReferenceItem
    {
        try {
            return DB::transaction(function () use ($new, $author): ReferenceItem {
                $key = $new->kind->naturalKey($new->name, $new->externalId);
                $this->ensureFree($new->kind, $key, null);

                return ReferenceItem::query()->create([
                    'kind' => $new->kind,
                    'code' => $this->nextCode($new->kind),
                    'natural_key' => $key,
                    'external_id' => $new->externalId,
                    'stix_id' => $new->stixId,
                    'name' => $new->name,
                    'description' => $new->description,
                    'details' => $new->attributes,
                    'author_id' => $author->id,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Already in Reference Data');
        }
    }

    /**
     * @throws StaleRecord
     * @throws ConflictHttpException
     * @throws ValidationException
     */
    public function change(ReferenceItem $item, int $version, ReferencePatch $patch, Principal $author): ReferenceItem
    {
        // Unchanged between this read and the row lock inside change(), or change() throws StaleRecord itself.
        if ($item->version !== $version) {
            throw new StaleRecord($item);
        }
        ReferenceAttributes::assertFit($item->kind, $patch->attributes, 'attributes');

        $changes = [];
        if ($patch->name !== null && $patch->name !== $item->name) {
            if ($item->kind->profile()->namedByExternalId) {
                throw ValidationException::withMessages(['name' => ['A Vulnerability is named by its CVE id']]);
            }
            $key = $item->kind->naturalKey($patch->name, $item->external_id);
            $this->ensureFree($item->kind, $key, $item->id);
            $changes += ['name' => $patch->name, 'natural_key' => $key];
        }
        if ($patch->description !== null) {
            $changes['description'] = $patch->description;
        }
        if ($patch->attributes !== [] || $patch->removeAttributes !== []) {
            $changes['details'] = [...array_diff_key($item->details, array_flip($patch->removeAttributes)), ...$patch->attributes];
        }

        try {
            return $item->change($version, $changes, $author);
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Already in Reference Data');
        }
    }

    /**
     * @throws ValidationException
     */
    public function relate(ReferenceItem $source, RelationType $type, ReferenceItem $target, Principal $author): ReferenceRelation
    {
        if (! $type->allows($source->kind, $target->kind)) {
            throw ValidationException::withMessages(['target' => ["A {$source->kind->value} cannot {$type->value} a {$target->kind->value}"]]);
        }

        return ReferenceRelation::query()->firstOrCreate(
            ['type' => $type, 'source_id' => $source->id, 'target_id' => $target->id],
            ['author_id' => $author->id],
        );
    }

    public function ensureFree(RefKind $kind, string $key, ?string $otherThan): void
    {
        $code = ReferenceItem::query()->where('kind', $kind)->where('natural_key', $key)
            ->when($otherThan !== null, static fn ($q) => $q->where('id', '!=', $otherThan))
            ->value('code');
        if (is_string($code)) {
            throw new CodedConflict("Already in Reference Data as {$code}", [$code]);
        }
    }

    /** Gap-free per kind: the advisory lock holds until the surrounding transaction ends, so a rollback frees the number. */
    public function nextCode(RefKind $kind): string
    {
        return $kind->format($this->lastNumber($kind) + 1);
    }

    /** The highest number issued for the kind, taken under the kind's code lock. */
    public function lastNumber(RefKind $kind): int
    {
        $prefix = $kind->codePrefix();
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["reference-code:{$prefix}"]);
        $last = DB::table('reference_items')->where('kind', $kind->value)
            ->selectRaw('coalesce(max(substr(code, ?)::int), 0) as n', [strlen($prefix) + 2])->value('n');

        return is_numeric($last) ? (int) $last : 0;
    }
}
