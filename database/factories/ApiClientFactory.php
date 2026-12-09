<?php

namespace Database\Factories;

use App\Models\ApiClient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApiClient>
 */
class ApiClientFactory extends Factory
{
    protected $model = ApiClient::class;

    public function definition(): array
    {
        $issued = ApiClient::issueToken();

        return [
            'name' => fake()->unique()->company().' app',
            'notes' => fake()->optional()->sentence(),
            'token_hash' => $issued['token_hash'],
            'token_prefix' => $issued['token_prefix'],
        ];
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes) => [
            'revoked_at' => now(),
        ]);
    }

    /**
     * @return array{0: ApiClient, 1: string}
     */
    public function createWithPlainToken(array $attributes = []): array
    {
        $issued = ApiClient::issueToken();

        $client = $this->create(array_merge($attributes, [
            'token_hash' => $issued['token_hash'],
            'token_prefix' => $issued['token_prefix'],
        ]));

        return [$client, $issued['plain']];
    }
}
