<?php

test('api docs are public and show the projects contract', function () {
    $this->get('/api-docs')
        ->assertOk()
        ->assertSee('Projects API', false)
        ->assertSee('Authorization: Bearer YOUR_TOKEN', false)
        ->assertSee(url('/api/projects'), false)
        ->assertSee('bachelor_thesis', false)
        ->assertSee('master_thesis', false)
        ->assertSee('methods', false)
        ->assertSee('Numerical', false)
        ->assertSee('Null when the project has no full text', false)
        ->assertSee('sign in with their TU/e account', false)
        ->assertSee('Unauthorized', false);
});
