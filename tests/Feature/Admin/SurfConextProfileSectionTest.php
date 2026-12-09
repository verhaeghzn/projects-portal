<?php

use App\Livewire\SurfConextProfileSection;
use Filament\Actions\Testing\TestAction;

use function Pest\Livewire\livewire;

function disconnectAction(): TestAction
{
    return TestAction::make('disconnect')->schemaComponent('surfConextActions');
}

beforeEach(function () {
    seedTestData();
    config(['saml.enabled' => true]);
});

test('a linked account shows the section and can disconnect', function () {
    $admin = authenticateAs(createUserWithRole('Administrator', ['surf_id' => 'surf-123']));

    livewire(SurfConextProfileSection::class)
        ->assertSee('SURF Conext')
        ->assertSee('Your admin account is linked to SURF Conext.')
        ->assertActionVisible(disconnectAction())
        ->callAction(disconnectAction())
        ->assertNotified()
        ->assertSee('Your admin account is not linked to SURF Conext.')
        ->assertDontSee('Disconnect SURF Conext');

    expect($admin->refresh()->surf_id)->toBeNull();
});

test('an unlinked account sees how to link and no disconnect button', function () {
    authenticateAs(createUserWithRole('Administrator', ['surf_id' => null]));

    livewire(SurfConextProfileSection::class)
        ->assertSee('Your admin account is not linked to SURF Conext.')
        ->assertDontSee('Disconnect SURF Conext');
});

test('the section is empty when SAML is disabled', function () {
    config(['saml.enabled' => false]);
    authenticateAs(createUserWithRole('Administrator', ['surf_id' => 'surf-123']));

    livewire(SurfConextProfileSection::class)
        ->assertDontSee('SURF Conext');
});

test('the profile page renders with the section', function () {
    authenticateAs(createUserWithRole('Administrator', ['surf_id' => 'surf-123']));

    $this->get('/admin/my-profile')
        ->assertSuccessful()
        ->assertSee('Disconnect SURF Conext');
});
