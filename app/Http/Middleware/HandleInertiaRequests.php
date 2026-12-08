<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Data\PrincipalData;
use App\Data\ReverbClientData;
use App\Models\Principal;
use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * `auth.user` is the signed-in person; `reverb` is the public Reverb address for the Echo client (null when live updates are off).
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => ['user' => fn (): ?PrincipalData => $this->user($request)],
            'reverb' => fn (): ?ReverbClientData => ReverbClientData::fromConfig(),
        ];
    }

    private function user(Request $request): ?PrincipalData
    {
        $principal = $request->user();

        return $principal instanceof Principal ? PrincipalData::fromPrincipal($principal) : null;
    }
}
