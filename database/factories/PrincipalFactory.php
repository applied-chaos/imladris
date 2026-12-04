<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Principal;
use App\Models\PrincipalKind;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Principal> */
final class PrincipalFactory extends Factory
{
    protected $model = Principal::class;

    public function definition(): array
    {
        $username = fake()->unique()->userName();

        return [
            'kind' => PrincipalKind::Human,
            'issuer' => 'https://idp.test',
            'subject' => fake()->uuid(),
            'username' => $username,
            'display_name' => $username,
            'is_admin' => false,
        ];
    }

    public function admin(): self
    {
        return $this->state(['is_admin' => true]);
    }
}
