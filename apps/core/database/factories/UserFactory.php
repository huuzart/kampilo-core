<?php

namespace Database\Factories;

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
            // Explicit synthetic fixtures, never a runtime default for an account.
            'name' => fake()->lastName(),
            'first_name' => fake()->firstName(),
            'address_street' => fake()->streetName(),
            'address_number' => (string) fake()->numberBetween(1, 200),
            'address_postal_code' => '9000',
            'address_city' => 'Synthetische testplaats',
            'address_country' => 'België',
            'phone' => '+32 470 00 00 00',
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    /** A historical account must supply its own missing details. */
    public function incompleteProfile(): static
    {
        return $this->state(fn (array $attributes) => [
            'first_name' => null, 'address_street' => null, 'address_number' => null,
            'address_postal_code' => null, 'address_city' => null, 'address_country' => null,
            'phone' => null, 'profile_incomplete' => true,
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

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
