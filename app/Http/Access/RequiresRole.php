<?php

declare(strict_types=1);

namespace App\Http\Access;

use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Models\Principal;
use Attribute;
use Illuminate\Http\Request;

/** The route's `{code}` Incident, at least `$minimum`; `$human` also refuses Agents. Non-members get 404. */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class RequiresRole implements AccessRequirement
{
    public function __construct(public Role $minimum, public bool $human = false) {}

    public function check(Request $request, Principal $principal): void
    {
        $code = $request->route('code');
        assert(is_string($code));
        $access = $this->human
            ? IncidentAccess::requireHuman($principal, $code, $this->minimum)
            : IncidentAccess::require($principal, $code, $this->minimum);
        $request->attributes->set(IncidentAccess::class, $access);
    }
}
