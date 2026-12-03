<?php

namespace Database\Factories;

use App\Enums\IdentityType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'idEstado' => User::INACTIVE_STATE_ID,
        ];
    }

    /**
     * Indicate that the user account is active.
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'idEstado' => User::ACTIVE_STATE_ID,
        ]);
    }

    /**
     * Indicate that the user is a DATAella employee.
     */
    public function internal(): static
    {
        return $this->state(fn (array $attributes) => [
            'company_id' => null,
            'identity_type' => IdentityType::DataellaEmployee,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
