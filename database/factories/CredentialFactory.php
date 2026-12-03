<?php

namespace Database\Factories;

use App\Enums\CredentialKind;
use App\Enums\CredentialOwner;
use App\Enums\CredentialSensitivity;
use App\Models\Client;
use App\Models\Credential;
use App\Support\Vault\VaultCipher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A credential sealed with the test vault key. Its secret is "factory-secret-<id>" unless
 * given with secret().
 *
 * @extends Factory<Credential>
 */
class CredentialFactory extends Factory
{
    protected $model = Credential::class;

    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'service_id' => null,
            'label' => 'cPanel '.fake()->domainWord(),
            'kind' => CredentialKind::Login,
            'url' => 'https://'.fake()->domainName().':2083',
            'username' => fake()->userName(),
            'owner' => CredentialOwner::Us,
            'sensitivity' => CredentialSensitivity::Normal,
        ];
    }

    /** Seals this secret instead of the default one. */
    public function secret(string $secret): static
    {
        return $this->afterCreating(fn (Credential $credential) => self::seal($credential, $secret));
    }

    public function high(): static
    {
        return $this->state(['sensitivity' => CredentialSensitivity::High]);
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (Credential $credential) => self::seal($credential, "factory-secret-{$credential->id}"));
    }

    private static function seal(Credential $credential, string $secret): void
    {
        app(VaultCipher::class)->seal($credential, $secret);
        $credential->saveQuietly();
    }
}
