<?php

use App\Filament\Resources\ApiClients\Pages\CreateApiClient;
use App\Filament\Resources\ApiClients\Pages\EditApiClient;
use App\Filament\Resources\ApiClients\Pages\ListApiClients;
use App\Models\ApiClient;

use function Pest\Livewire\livewire;

beforeEach(function () {
    seedTestData();
    $this->admin = authenticateAs(createUserWithRole('Administrator'));
});

test('api tokens are admin only', function () {
    authenticateAs(createUserWithRole('Staff member - supervisor'));

    $this->get('/admin/api-tokens')->assertForbidden();
});

test('admin can create a token and sees the secret once', function () {
    $this->get('/admin/api-tokens')->assertSuccessful();

    livewire(ListApiClients::class)
        ->assertSee('API docs');

    livewire(CreateApiClient::class)
        ->fillForm([
            'name' => 'MechE app',
            'notes' => 'Backend of the MechE app',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $client = ApiClient::where('name', 'MechE app')->first();
    $flashed = session('api_client_plain_token');

    expect($client)->not->toBeNull()
        ->and($client->created_by_id)->toBe($this->admin->id)
        ->and($client->notes)->toBe('Backend of the MechE app')
        ->and($flashed['id'])->toBe($client->id)
        ->and(hash('sha256', $flashed['token']))->toBe($client->token_hash)
        ->and($client->token_prefix)->toBe(substr($flashed['token'], 0, 11))
        ->and($client->token_hash)->not->toBe($flashed['token']);

    $this->get('/admin/api-tokens/'.$client->id.'/edit')
        ->assertSuccessful()
        ->assertSee($flashed['token'], false)
        ->assertSee('Copy this token now', false);

    $this->withToken($flashed['token'])
        ->getJson('/api/projects')
        ->assertOk();
});

test('rotating a token replaces the secret and revoking rejects it', function () {
    [$client, $token] = ApiClient::factory()->createWithPlainToken(['name' => 'MechE app']);

    livewire(EditApiClient::class, ['record' => $client->id])
        ->callAction('rotate');

    $this->getJson('/api/projects', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();

    $edit = $this->actingAs($this->admin, 'web')->get('/admin/api-tokens/'.$client->id.'/edit');
    $edit->assertSuccessful();

    preg_match('/pp_[a-f0-9]{64}/', $edit->getContent(), $matches);
    expect($matches[0] ?? null)->not->toBeNull()->and($matches[0])->not->toBe($token);

    $this->getJson('/api/projects', ['Authorization' => 'Bearer '.$matches[0]])->assertOk();

    $this->actingAs($this->admin, 'web');

    livewire(EditApiClient::class, ['record' => $client->id])
        ->callAction('revoke');

    expect($client->fresh()->isRevoked())->toBeTrue();
    $this->getJson('/api/projects', ['Authorization' => 'Bearer '.$matches[0]])->assertUnauthorized();

    $this->actingAs($this->admin, 'web');

    livewire(EditApiClient::class, ['record' => $client->fresh()->id])
        ->callAction('reactivate');

    expect($client->fresh()->isRevoked())->toBeFalse();
    $this->getJson('/api/projects', ['Authorization' => 'Bearer '.$matches[0]])->assertOk();
});
