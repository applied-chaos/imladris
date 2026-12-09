<?php

declare(strict_types=1);

namespace App\Entities;

enum MergeRefusal: string
{
    case Itself = 'entity.merge_itself';
    case AlreadyMerged = 'entity.already_merged';
    case TargetMerged = 'entity.merge_target_merged';
    case Merged = 'entity.merged';
    case NotMerged = 'entity.not_merged';

    public function message(): string
    {
        return match ($this) {
            self::Itself => 'An Entity cannot be merged into itself.',
            self::AlreadyMerged => 'This Entity is already merged into a different Entity.',
            self::TargetMerged => 'The Entity to merge into has itself been merged; merge into the Entity it points at.',
            self::Merged => 'This Entity is merged into another; change that Entity instead.',
            self::NotMerged => 'This Entity is not merged; name the identifiers to split off.',
        };
    }
}
