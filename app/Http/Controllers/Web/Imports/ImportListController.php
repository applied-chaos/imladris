<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Imports;

use App\Data\ImportListPageData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Imports\Import;
use App\Imports\ImportListFilter;
use App\Imports\ImportPresenter;
use App\Incidents\Role;
use App\Web\Capabilities;
use App\Web\Paging;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ImportListController extends Controller
{
    public function __construct(private readonly ImportPresenter $presenter) {}

    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code): Response
    {
        $access = $this->access($request);
        $caps = Capabilities::of($access, $this->principal($request));
        $status = ImportListFilter::tryFrom($request->string('status')->toString());

        $all = $this->presenter->imports(array_values(Import::query()->where('incident_id', $access->incident->id)->orderByDesc('created_at')->orderByDesc('code')->get()->all()));
        $counts = [];
        foreach ($all as $row) {
            $key = ImportListFilter::of($row)->value;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        $shown = $status === null ? $all : array_values(array_filter($all, static fn ($row): bool => ImportListFilter::of($row) === $status));

        $page = Paging::from($request)->slice($shown);

        return Inertia::render('Imports/Index', ['list' => new ImportListPageData($page['rows'], $status->value ?? 'all', $counts, $caps->write(), $page['total'], $page['offset'], Paging::SIZE)]);
    }
}
