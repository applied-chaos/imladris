<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Timeline\Columns;
use App\Timeline\TimelineFilter;
use Illuminate\Foundation\Http\FormRequest;

/** The Timeline's query string. List parameters work as `host=HO-001&host=HO-002` and as `host[]=HO-001`. */
final class TimelineQueryRequest extends FormRequest
{
    private const LISTS = ['review_state', 'kind', 'host', 'user_account', 'observation', 'tag', 'actor_side', 'basis', 'columns'];

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $rules = [];
        foreach (TimelineFilter::rules() as $key => $rule) {
            $rules[str_replace(['time_from', 'time_to'], ['from', 'to'], $key)] = $rule;
        }

        return [...$rules, 'event' => ['sometimes', 'string', 'max:20'], 'limit' => ['nullable', 'integer', 'min:1', 'max:500'], 'offset' => ['nullable', 'integer', 'min:0'], 'columns' => ['sometimes', 'array'], 'columns.*' => ['string']];
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        $lists = [];
        $scalars = [];
        $raw = $this->server('QUERY_STRING');
        foreach (explode('&', is_string($raw) ? $raw : '') as $pair) {
            if ($pair === '') {
                continue;
            }
            [$key, $value] = [...explode('=', $pair, 2), ''];
            $key = rawurldecode(str_replace('+', ' ', $key));
            $value = rawurldecode(str_replace('+', ' ', $value));
            // `key[]` as sent, `key[0]` as the Inertia page URL echoes it back after a reload.
            $name = preg_replace('/\[\d*\]$/', '', $key) ?? $key;
            if (in_array($name, self::LISTS, true)) {
                $lists[$name][] = $value;
            } else {
                $scalars[$name] = $value;
            }
        }

        return [...$scalars, ...$lists];
    }

    public function filter(): TimelineFilter
    {
        $in = $this->validated();

        return TimelineFilter::fromInput([...$in, 'time_from' => $in['from'] ?? null, 'time_to' => $in['to'] ?? null]);
    }

    public function openEvent(): ?string
    {
        $code = $this->validated('event');

        return is_string($code) && $code !== '' ? $code : null;
    }

    public function limit(): ?int
    {
        $limit = $this->validated('limit');

        return is_numeric($limit) ? (int) $limit : null;
    }

    public function offset(): int
    {
        $offset = $this->validated('offset');

        return is_numeric($offset) ? (int) $offset : 0;
    }

    /** @return list<string> Time first */
    public function columns(): array
    {
        $given = $this->validated('columns');

        return Columns::normalise(is_array($given) ? array_values(array_filter($given, is_string(...))) : null);
    }
}
