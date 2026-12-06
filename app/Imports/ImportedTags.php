<?php

declare(strict_types=1);

namespace App\Imports;

use App\Tags\Tags;
use App\Tags\TagUse;
use Illuminate\Validation\ValidationException;

final class ImportedTags
{
    public function __construct(private readonly Tags $tags) {}

    /** @throws RecordError */
    public function add(ApplyContext $ctx, BundleRecord $bundled, Applied $applied): Applied
    {
        $names = $bundled->strings('tags');
        if ($names === []) {
            return $applied;
        }
        $held = $this->heldIds($applied);
        try {
            foreach ($names as $name) {
                $this->tags->apply($ctx->incident, $applied->record, $name, null, $ctx->author);
            }
        } catch (ValidationException $e) {
            throw new RecordError('tags: '.$e->validator->errors()->first());
        }
        if ($applied->outcome === Outcome::Created) {
            return $applied;
        }
        $gained = array_values(array_diff($this->heldIds($applied), $held));

        return new Applied($applied->record, $applied->code, $applied->outcome, $applied->warnings, [...$applied->added, ...$gained]);
    }

    /** @return list<string> */
    private function heldIds(Applied $applied): array
    {
        return array_values(TagUse::query()->where('taggable_id', $applied->record->id)->get()->map(static fn (TagUse $use): string => $use->id)->all());
    }
}
