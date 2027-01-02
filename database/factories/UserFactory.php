<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Account;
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
            'login_code_hash' => null,
            'login_code_set_at' => null,
            'role' => Role::AccountManager,
            'active' => true,
            'office_id' => null,
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    public function owner(): static
    {
        return $this->state(fn (): array => ['role' => Role::Owner]);
    }

    public function finance(): static
    {
        return $this->state(fn (): array => ['role' => Role::Finance]);
    }

    public function accountManager(): static
    {
        return $this->state(fn (): array => ['role' => Role::AccountManager]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['active' => false]);
    }

    public function forOffice(int $officeId): static
    {
        return $this->state(fn (): array => ['office_id' => $officeId]);
    }

    public function forOwnAccount(Account $account): static
    {
        return $this->state(fn (): array => ['office_id' => $account->office_id, 'own_account_id' => $account->id]);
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
