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
 * Applies a validated bundle to an Incident inside the caller's transaction. Each record matches
 * an existing record by natural key first; any refused record fails the whole bundle, with every problem reported.
 */
final class ApplyBundle
{
    public function __construct(private readonly RecordHandlers $handlers, private readonly MarkingPolicy $markings, private readonly ImportedTags $tags) {}

    /** @throws InvalidBundle */
    public function __invoke(Incident $incident, Import $import, Bundle $bundle, Principal $author): void
    {
        try {
            DB::transaction(fn () => $this->apply($incident, $import, $bundle, $author, mode: ApplyMode::Fast));
        } catch (InvalidBundle) {
            $this->apply($incident, $import, $bundle, $author, mode: ApplyMode::Collect);
        }
    }

    /** @throws InvalidBundle */
    private function apply(Incident $incident, Import $import, Bundle $bundle, Principal $author, ApplyMode $mode): void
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
                $this->attempt($ctx, $id, $problems, $mode, function () use ($handler, $record, $ctx, $id): void {
                    $applied = $handler->apply($record, $ctx);
                    $ctx->note($id, $handler->type(), $this->tags->add($ctx, $record, $applied));
                });
            }
        }
        foreach ($this->handlers->ordered() as $handler) {
            foreach ($bundle->records as $record) {
                if ($record->type() === $handler->type()->value && $ctx->resolved($record->id()) !== null) {
                    $this->attempt($ctx, $record->id(), $problems, $mode, fn () => $handler->settleLinks($record, $ctx));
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
    private function attempt(ApplyContext $ctx, string $id, array &$problems, ApplyMode $mode, Closure $action): void
    {
        if ($ctx->failed($id)) {
            return;
        }
        try {
            $mode === ApplyMode::Collect ? DB::transaction($action) : $action();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach (array_filter((array) $messages, is_string(...)) as $message) {
                    $this->fail($ctx, $id, $problems, "{$field}: {$message}", $mode);
                }
            }
        } catch (RecordError $e) {
            $this->fail($ctx, $id, $problems, $e->getMessage(), $mode);
        } catch (HttpException $e) {
            $this->fail($ctx, $id, $problems, $e->getMessage(), $mode);
        } catch (UniqueConstraintViolationException) {
            $this->fail($ctx, $id, $problems, 'already recorded in this Incident', $mode);
        }
    }

    /** @param list<string> $problems */
    private function fail(ApplyContext $ctx, string $id, array &$problems, string $message, ApplyMode $mode): void
    {
        $ctx->fail($id);
        $problems[] = "record {$id}: {$message}";
        if ($mode === ApplyMode::Fast) {
            throw new InvalidBundle($problems);
        }
    }
}
