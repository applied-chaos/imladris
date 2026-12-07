<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Incidents\IncidentAccess;
use App\Incidents\IncidentStatus;
use App\Incidents\Role;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Tags\Taggable;
use App\Tags\TagUse;
use App\Timeline\ActorSide;
use App\Timeline\Event;
use App\Timeline\EventBasis;
use App\Timeline\Events;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** ADR 0040: moves the `basis:<value>` and `actor-unconfirmed` Tags of an Incident's Events into their fields. */
final class EventFieldsFromTags extends Command
{
    protected $signature = 'events:fields-from-tags
        {incident : Incident code, such as INC-0002}
        {--as= : Username of the Analyst or Lead (a person, member of the Incident) the edits are made by}';

    protected $description = 'Set empty Event Basis from basis:<value> Tags and Actor side unknown from actor-unconfirmed; the Tags stay';

    public function handle(Events $events): int
    {
        $author = Principal::query()->where('username', (string) $this->option('as'))->first();
        if ($author === null || $author->kind !== PrincipalKind::Human) {
            return $this->refuse('--as must name a person');
        }
        try {
            $access = IncidentAccess::require($author, (string) $this->argument('incident'), Role::Analyst);
        } catch (HttpExceptionInterface) {
            return $this->refuse('--as must be an Analyst or Lead of that Incident');
        }
        if ($access->incident->status === IncidentStatus::Closed) {
            return $this->refuse('The Incident is closed; reopen it first');
        }

        /** @var array<string, list<string>> $tags Event id to its Tag names */
        $tags = [];
        foreach (TagUse::query()->with('tag')->where('incident_id', $access->incident->id)->where('taggable_type', Taggable::Event)->get() as $use) {
            $use->tag === null || $tags[$use->taggable_id][] = $use->tag->name;
        }

        $basis = 0;
        $actor = 0;
        $conflicts = 0;
        foreach (Event::query()->where('incident_id', $access->incident->id)->whereIn('id', array_keys($tags))->orderBy('code')->get() as $event) {
            if ($event->isStatusChange()) {
                continue;
            }
            $names = $tags[$event->id];
            $columns = [];
            $found = array_values(array_filter(array_map(static fn (string $n): ?EventBasis => str_starts_with($n, 'basis:') ? EventBasis::tryFrom(substr($n, 6)) : null, $names)));
            if ($event->basis === null && count($found) === 1) {
                $columns['basis'] = $found[0];
            } elseif ($event->basis === null && count($found) > 1) {
                $conflicts++;
                $this->warn("{$event->code}: more than one basis Tag, left as it is");
            }
            if ($event->actor_side === null && in_array('actor-unconfirmed', $names, true)) {
                $columns['actor_side'] = ActorSide::Unknown;
            }
            if ($columns === []) {
                continue;
            }
            $events->edit($event, $event->version, $columns, null, null, null, null, $author);
            $basis += isset($columns['basis']) ? 1 : 0;
            $actor += isset($columns['actor_side']) ? 1 : 0;
        }

        $this->info("Set Basis on {$basis} Events and Actor side on {$actor}; {$conflicts} left for conflicting basis Tags. The Tags are still there.");

        return self::SUCCESS;
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
