<?php

declare(strict_types=1);

namespace App\Imports;

use App\Incidents\Incident;
use App\Models\Principal;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Applies a validated bundle to an Incident inside the caller's transaction. Each record runs in a savepoint and matches
 * an existing record by natural key first; any refused record fails the whole bundle, with every problem reported.
 */
final class ApplyBundle
{
    public function __construct(private readonly RecordHandlers $handlers, private readonly MarkingPolicy $markings) {}

    /**
     * A bundle that applies cleanly is written without per-record savepoints: every savepoint holds a lock and a
     * subtransaction id until commit, which makes large bundles slow and exhausts the lock table. The first refused
     * record abandons that pass, and the bundle is applied again with a savepoint per record to collect every problem.
     *
     * @throws InvalidBundle
     */
    public function __invoke(Incident $incident, Import $import, Bundle $bundle, Principal $author): void
    {
        try {
            DB::transaction(fn () => $this->apply($incident, $import, $bundle, $author, savepoints: false));
        } catch (InvalidBundle) {
            $this->apply($incident, $import, $bundle, $author, savepoints: true);
        }
    }

    /** @throws InvalidBundle */
    private function apply(Incident $incident, Import $import, Bundle $bundle, Principal $author, bool $savepoints): void
    {
        $byId = [];
        foreach ($bundle->records as $record) {
            $byId[$record->id()] = $record;
        }
        $ctx = new ApplyContext($incident, $import, $author, $byId, $this->markings);
        $problems = [];

        foreach ($this->handlers->ordered() as $handler) {
            $mine = array_values(array_filter($bundle->records, static fn (BundleRecord $r): bool => $r->type() === $handler->type()->value));
            foreach ($handler->order($mine) as $record) {
                $id = $record->id();
                $this->attempt($ctx, $id, $problems, $savepoints, function () use ($handler, $record, $ctx, $id): void {
                    $ctx->note($id, $handler->type(), $handler->apply($record, $ctx));
                });
            }
        }
        foreach ($this->handlers->ordered() as $handler) {
            foreach ($bundle->records as $record) {
                if ($record->type() === $handler->type()->value && $ctx->resolved($record->id()) !== null) {
                    $this->attempt($ctx, $record->id(), $problems, $savepoints, fn () => $handler->settleLinks($record, $ctx));
                }
            }
        }
        // Records no handler reached (a type with no handler entry) are a bug in the registry, not in the bundle.
        if ($problems !== []) {
            throw new InvalidBundle($problems);
        }
    }

    /**
     * @param  list<string>  $problems
     * @param  Closure(): void  $action
     */
    private function attempt(ApplyContext $ctx, string $id, array &$problems, bool $savepoints, Closure $action): void
    {
        if ($ctx->failed($id)) {
            return;
        }
        try {
            $savepoints ? DB::transaction($action) : $action();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach (array_filter((array) $messages, is_string(...)) as $message) {
                    $this->fail($ctx, $id, $problems, "{$field}: {$message}", $savepoints);
                }
            }
        } catch (RecordError $e) {
            $this->fail($ctx, $id, $problems, $e->getMessage(), $savepoints);
        } catch (HttpException $e) {
            $this->fail($ctx, $id, $problems, $e->getMessage(), $savepoints);
        } catch (UniqueConstraintViolationException) {
            $this->fail($ctx, $id, $problems, 'already recorded in this Incident', $savepoints);
        }
    }

    /** @param list<string> $problems */
    private function fail(ApplyContext $ctx, string $id, array &$problems, string $message, bool $savepoints): void
    {
        $ctx->fail($id);
        $problems[] = "record {$id}: {$message}";
        if (! $savepoints) {
            throw new InvalidBundle($problems);
        }
    }
}
