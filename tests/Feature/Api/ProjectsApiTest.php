<?php

use App\Models\ApiClient;
use App\Models\ProjectSupervisor;
use App\Models\ProjectType;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Support\ProjectsApiCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedTestData();
});

test('projects api requires a bearer token', function () {
    $this->getJson('/api/projects')
        ->assertUnauthorized()
        ->assertJson(['message' => 'Unauthorized']);

    [$client, $token] = ApiClient::factory()->createWithPlainToken();

    $this->withToken('not-the-token')
        ->getJson('/api/projects')
        ->assertUnauthorized();

    $client->update(['revoked_at' => now()]);

    $this->withToken($token)
        ->getJson('/api/projects')
        ->assertUnauthorized();
});

test('projects api returns the open project contract for the calling machine user', function () {
    [$client, $token] = ApiClient::factory()->createWithPlainToken(['name' => 'MechE app']);
    [$other] = ApiClient::factory()->createWithPlainToken(['name' => 'Other app']);

    $project = createProject([
        'name' => 'COMSOL vs PyFEM',
        'short_description' => 'This Bachelor project compares the open finite-element code PyFEM with ...',
        'richtext_content' => '<p>Computational modelling plays a <strong>key role</strong>.</p><p>Second paragraph.</p>',
        'project_number' => '25MOMREMM01',
        'featured_image' => 'projects/example.png',
        'is_published' => true,
        'is_public' => false,
    ]);

    $project->organization->update(['name' => 'TU/e']);
    $project->types()->sync([
        ProjectType::where('slug', 'bachelor_thesis')->value('id'),
    ]);

    $supervisor = $project->supervisorLinks->first()->supervisor;
    $supervisor->update([
        'name' => 'Joris Remmers',
        'email' => 'j.j.c.remmers@tue.nl',
        'avatar_url' => 'avatars/joris.jpg',
    ]);
    $supervisor->group->update([
        'name' => 'Group Remmers',
        'external_url' => 'https://www.jorisremmers.com',
    ]);
    $supervisor->group->section->update([
        'name' => 'Mechanics of Materials',
    ]);
    $supervisor->group->section->refresh();

    ProjectSupervisor::create([
        'project_id' => $project->id,
        'external_supervisor_name' => 'External Person',
        'order_rank' => 2,
    ]);

    $project->tags()->sync([
        Tag::factory()->category(TagCategory::Nature)->create(['name' => 'Numerical'])->id,
        Tag::factory()->category(TagCategory::Focus)->create(['name' => 'Metals'])->id,
        Tag::factory()->category(TagCategory::Group)->create(['name' => 'Internal group tag'])->id,
    ]);

    $hidden = createProject(['name' => 'Still a draft', 'is_published' => false]);
    $taken = createProject(['name' => 'Already taken'])->fresh();
    $taken->update(['student_name' => 'A Student', 'student_email' => 'student@tue.nl']);

    $project->refresh();

    $response = $this->withToken($token)->getJson('/api/projects');

    $response->assertOk()
        ->assertJsonPath('data.0', [
            'slug' => $project->slug,
            'url' => route('projects.show', $project),
            'title' => 'COMSOL vs PyFEM',
            'summary' => 'This Bachelor project compares the open finite-element code PyFEM with ...',
            'description' => "Computational modelling plays a key role.\nSecond paragraph.",
            'type' => 'bachelor_thesis',
            'project_number' => '25MOMREMM01',
            'organization' => 'TU/e',
            'image_url' => Storage::disk('public')->url('projects/example.png'),
            'methods' => ['Numerical'],
            'tags' => ['Metals'],
            'section' => [
                'slug' => $supervisor->group->section->slug,
                'name' => 'Mechanics of Materials',
            ],
            'group' => [
                'name' => 'Group Remmers',
                'url' => 'https://www.jorisremmers.com',
            ],
            'supervisors' => [
                [
                    'name' => 'Joris Remmers',
                    'email' => 'j.j.c.remmers@tue.nl',
                    'avatar_url' => Storage::disk('public')->url('avatars/joris.jpg'),
                ],
                ['name' => 'External Person', 'email' => null, 'avatar_url' => null],
            ],
            'updated_at' => $project->updated_at->toIso8601String(),
        ]);

    $response->assertJsonMissing(['title' => 'Still a draft']);
    $response->assertJsonMissing(['title' => 'Already taken']);
    $response->assertJsonMissing(['student_name' => 'A Student']);
    expect($response->json('data'))->toHaveCount(1);

    expect($client->fresh()->last_used_at)->not->toBeNull()
        ->and($other->fresh()->last_used_at)->toBeNull();
});

test('a project offered for both thesis types is listed once per type', function () {
    [, $token] = ApiClient::factory()->createWithPlainToken();

    $project = createProject([
        'name' => 'Bravo project',
        'is_published' => true,
    ]);
    $earlier = createProject([
        'name' => 'Alpha project',
        'is_published' => true,
    ]);

    $bachelor = ProjectType::where('slug', 'bachelor_thesis')->value('id');
    $master = ProjectType::where('slug', 'master_thesis')->value('id');
    $project->types()->sync([$bachelor, $master]);
    $earlier->types()->sync([$master]);

    $response = $this->withToken($token)->getJson('/api/projects');

    $response->assertOk();
    expect($response->json('data.*.title'))->toBe([
        'Alpha project',
        'Bravo project',
        'Bravo project',
    ])->and($response->json('data.*.type'))->toBe([
        'master_thesis',
        'bachelor_thesis',
        'master_thesis',
    ])->and($response->json('data.1.slug'))->toBe($response->json('data.2.slug'));
});

test('projects api serves a cached payload until a project is saved', function () {
    [, $token] = ApiClient::factory()->createWithPlainToken();

    Cache::put(ProjectsApiCache::KEY, [
        'data' => [
            ['slug' => 'from-cache'],
        ],
    ], now()->addMinutes(10));

    $this->withToken($token)
        ->getJson('/api/projects')
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'from-cache');

    createProject(['name' => 'Fresh project', 'is_published' => true]);

    $this->withToken($token)
        ->getJson('/api/projects')
        ->assertOk()
        ->assertJsonFragment(['title' => 'Fresh project']);
});

test('projects api allows sixty requests per minute for one token', function () {
    [, $token] = ApiClient::factory()->createWithPlainToken();

    for ($attempt = 0; $attempt < 60; $attempt++) {
        $this->withToken($token)->getJson('/api/projects')->assertOk();
    }

    $this->withToken($token)->getJson('/api/projects')->assertTooManyRequests();
});
