<?php

declare(strict_types=1);

namespace App\Actions;

use App\Filters\CommonFields;
use App\Filters\Fields;
use App\Filters\FilterField;
use App\Filters\FilterRegistry;
use App\Models\Principal;
use App\Tags\Taggable;
use Illuminate\Database\Eloquent\Builder;

final class ActionFilters
{
    private static ?FilterRegistry $registry = null;

    public static function registry(): FilterRegistry
    {
        return self::$registry ??= new FilterRegistry([
            ...CommonFields::for(Taggable::CourseOfAction, 'course_of_actions'),
            Fields::enum('status', ActionStatus::class, 'course_of_actions.status'),
            self::owner(),
        ], ['course_of_actions.code', 'course_of_actions.name']);
    }

    /** `owner:username`, or `owner:none` for an action nobody owns. */
    public static function owner(): FilterField
    {
        return new FilterField(
            'owner',
            static fn (string $v): string => strtolower($v),
            static function (Builder $q, mixed $c, mixed $name): void {
                assert(is_string($name));
                self::ownedBy($q, $name);
            },
        );
    }

    /** @param Builder<covariant \Illuminate\Database\Eloquent\Model> $query */
    public static function ownedBy(Builder $query, string $username): void
    {
        $name = strtolower($username);
        $name === 'none'
            ? $query->whereNull('course_of_actions.owner_id')
            : $query->whereExists(Principal::query()->toBase()->selectRaw('1')
                ->whereColumn('principals.id', 'course_of_actions.owner_id')->whereRaw('lower(username) = ?', [$name]));
    }
}
