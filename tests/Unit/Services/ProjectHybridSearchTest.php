<?php

use App\Services\ProjectHybridSearch;

beforeEach(function () {
    seedTestData();
});

test('tokenize keeps short acronyms such as AI', function () {
    $tokens = app(ProjectHybridSearch::class)->tokenize('AI and EBSD projects');

    expect($tokens)->toContain('ai')
        ->and($tokens)->toContain('ebsd')
        ->and($tokens)->toContain('and')
        ->and($tokens)->toContain('projects');
});

test('reciprocal rank fusion keeps keyword-only hits', function () {
    $hybrid = app(ProjectHybridSearch::class);

    $fused = $hybrid->fuseRanks(
        [10 => 5.0, 20 => 2.0],
        [30 => 0.9],
    );

    expect($fused)->toContain(10)
        ->and($fused)->toContain(20)
        ->and($fused)->toContain(30)
        ->and($fused[0])->toBe(10);
});

test('cosine similarity is one for identical unit vectors', function () {
    $hybrid = app(ProjectHybridSearch::class);
    $vector = [1.0, 0.0, 0.0];

    expect($hybrid->cosineSimilarity($vector, $vector))->toBe(1.0);
});
