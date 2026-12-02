<?php

use App\Models\ProjectEmbedding;
use App\Support\ProjectSearchDocument;
use Illuminate\Support\Facades\Artisan;
use Laravel\Ai\Embeddings;

beforeEach(function () {
    seedTestData();
});

test('projects index stores embeddings for published available projects', function () {
    createSupervisor();

    $project = createProject([
        'name' => 'Steel fatigue study',
        'is_published' => true,
    ]);

    $vector = Embeddings::fakeEmbedding(8);
    config(['ai.project_search.embedding_dimensions' => 8]);

    Embeddings::fake([
        [$vector],
    ]);

    $exitCode = Artisan::call('projects:index', ['--limit' => 25]);

    expect($exitCode)->toBe(0);

    $embedding = ProjectEmbedding::query()->where('project_id', $project->id)->first();
    expect($embedding)->not->toBeNull()
        ->and($embedding->source_hash)->toBe(ProjectSearchDocument::hash($project->fresh(['tags'])))
        ->and($embedding->embedding)->toBe($vector);
});

test('second index run with no edits generates no embeddings', function () {
    createSupervisor();

    $project = createProject([
        'name' => 'Already indexed',
        'is_published' => true,
    ]);

    config(['ai.project_search.embedding_dimensions' => 8]);
    $vector = Embeddings::fakeEmbedding(8);

    ProjectEmbedding::query()->create([
        'project_id' => $project->id,
        'source_hash' => ProjectSearchDocument::hash($project->fresh(['tags'])),
        'model' => config('ai.project_search.embedding_model'),
        'dimensions' => 8,
        'embedding' => $vector,
        'embedded_at' => now(),
        'attempts' => 0,
    ]);

    Embeddings::fake([]);

    $exitCode = Artisan::call('projects:index', ['--limit' => 25]);

    expect($exitCode)->toBe(0);
    Embeddings::assertNothingGenerated();
});

test('projects index status reports indexed pending and failed counts', function () {
    createSupervisor();

    createProject([
        'name' => 'Pending project',
        'is_published' => true,
    ]);

    $exitCode = Artisan::call('projects:index', ['--status' => true]);

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('Pending');
});
