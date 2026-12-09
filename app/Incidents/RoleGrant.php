<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Models\Principal;
use App\Records\Record;
use App\References\HasDisplayReference;
use App\References\ReferenceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Gives a Principal a Role on an Incident and, by inheritance, on its sub-incidents.
 *
 * @property string $incident_id
 * @property string $principal_id
 * @property Role $role
 * @property-read Incident $incident
 * @property-read Principal $principal
 * @property-read Principal|null $author
 */
final class RoleGrant extends Record
{
    use HasDisplayReference;

    protected $table = 'role_grants';

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::RoleGrant;
    }

    /**
     * Grants in force on the Incident: its own and its ancestors', with what the response shows loaded.
     *
     * @param  Builder<RoleGrant>  $query
     */
    public function scopeInForceOn(Builder $query, Incident $incident): void
    {
        $query->whereIn('incident_id', $incident->lineageIds())->with(['incident', 'principal', 'author']);
    }

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'role' => Role::class];
    }

    /**
     * Gives `$person` the Role on the Incident; throws `UniqueConstraintViolationException` when they already hold it.
     */
    public static function give(Incident $incident, Principal $person, Role $role, Principal $author): self
    {
        return self::query()->create(['incident_id' => $incident->id, 'principal_id' => $person->id, 'role' => $role, 'author_id' => $author->id]);
    }

    /** The grant held directly on the Incident, by id; 404 otherwise. */
    public static function inIncident(Incident $incident, string $id): self
    {
        return self::query()->where('incident_id', $incident->id)->whereIdOrReference($id)->first() ?? throw new NotFoundHttpException;
    }

    /** @return Builder<self> */
    public static function inForce(Incident $incident): Builder
    {
        return self::query()->inForceOn($incident)->orderBy('id');
    }
}
