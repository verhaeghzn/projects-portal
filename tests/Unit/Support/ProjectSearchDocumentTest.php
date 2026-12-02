<?php

use App\Models\Tag;
use App\Models\TagCategory;
use App\Support\ProjectSearchDocument;

beforeEach(function () {
    seedTestData();
});

test('project search document includes title short description body and nature tags', function () {
    createSupervisor();

    $project = createProject([
        'name' => 'EBSD of dual-phase steel',
        'short_description' => 'Map orientations',
        'richtext_content' => '<p>Use&nbsp;EBSD&nbsp;in&nbsp;the&nbsp;lab.</p>',
        'is_published' => true,
    ]);

    $nature = Tag::query()->firstOrCreate(
        ['slug' => 'experimental'],
        ['name' => 'Experimental', 'category' => TagCategory::Nature],
    );
    $project->tags()->sync([$nature->id]);
    $project->load('tags');

    $document = ProjectSearchDocument::for($project);

    expect($document)->toContain('EBSD of dual-phase steel')
        ->and($document)->toContain('Map orientations')
        ->and($document)->toContain('Use EBSD in the lab.')
        ->and($document)->toContain('Methods: Experimental');

    $hash = ProjectSearchDocument::hash($project);
    expect($hash)->toHaveLength(64)
        ->and($hash)->toBe(hash('sha256', $document));
});
