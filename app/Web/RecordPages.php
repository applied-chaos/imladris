<?php

declare(strict_types=1);

namespace App\Web;

use App\Data\RecordListPageData;
use App\Incidents\IncidentAccess;
use App\Models\Principal;
use App\Records\Listing;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class RecordPages
{
    public function __construct(private readonly Listing $listing) {}

    public function list(IncidentAccess $access, Principal $viewer, string $filter, int $offset, int $limit): RecordListPageData
    {
        try {
            $result = $this->listing->page($access->incident, $viewer, $filter, $limit, $offset);
        } catch (ValidationException $e) {
            $first = Arr::first(Arr::wrap($e->errors()['filter'] ?? null));
            $message = is_string($first) ? $first : $e->getMessage();

            return new RecordListPageData([], 0, $offset, $limit, $filter, $message);
        }

        return new RecordListPageData($result['rows'], $result['total'], $offset, $limit, $filter, null);
    }
}
