<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectEmbedding;
use App\Support\ProjectSearchDocument;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Embeddings;
use Throwable;

class ProjectEmbeddingService
{
    public function configuredModel(): string
    {
        return (string) config('ai.project_search.embedding_model', 'text-embedding-3-small');
    }

    public function configuredDimensions(): int
    {
        return (int) config('ai.project_search.embedding_dimensions', 1536);
    }

    public function isCurrent(?ProjectEmbedding $embedding, string $sourceHash): bool
    {
        if ($embedding === null) {
            return false;
        }

        return $embedding->isCurrent(
            $sourceHash,
            $this->configuredModel(),
            $this->configuredDimensions(),
        );
    }

    public function isInBackoff(?ProjectEmbedding $embedding, string $sourceHash): bool
    {
        if ($embedding === null || $embedding->failed_at === null) {
            return false;
        }

        if ($embedding->source_hash !== $sourceHash) {
            return false;
        }

        $minutes = $this->backoffMinutes((int) $embedding->attempts);

        return $embedding->failed_at->gt(now()->subMinutes($minutes));
    }

    public function backoffMinutes(int $attempts): int
    {
        $steps = [1, 2, 4, 8, 16, 32, 60];
        $index = max(0, min(count($steps) - 1, $attempts - 1));

        return $steps[$index];
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @return array{succeeded: int, failed: int, skipped: int}
     */
    public function embedBatch(Collection $projects): array
    {
        $succeeded = 0;
        $failed = 0;
        $skipped = 0;

        if ($projects->isEmpty()) {
            return compact('succeeded', 'failed', 'skipped');
        }

        $prepared = [];
        foreach ($projects as $project) {
            $document = ProjectSearchDocument::for($project);
            $hash = hash('sha256', $document);
            $existing = $project->embedding;

            if ($this->isCurrent($existing, $hash)) {
                $skipped++;

                continue;
            }

            if ($this->isInBackoff($existing, $hash)) {
                $skipped++;

                continue;
            }

            $prepared[] = [
                'project' => $project,
                'document' => $document,
                'hash' => $hash,
            ];
        }

        if ($prepared === []) {
            return compact('succeeded', 'failed', 'skipped');
        }

        $batchSize = max(1, (int) config('ai.project_search.embedding_batch_size', 10));
        $timeout = (int) config('ai.project_search.embedding_index_timeout', 30);
        $model = $this->configuredModel();
        $dimensions = $this->configuredDimensions();

        foreach (array_chunk($prepared, $batchSize) as $chunk) {
            $inputs = array_map(fn (array $item) => $item['document'], $chunk);

            try {
                $response = Embeddings::for($inputs)
                    ->dimensions($dimensions)
                    ->timeout($timeout)
                    ->generate(model: $model);
            } catch (Throwable $e) {
                foreach ($chunk as $item) {
                    $this->recordFailure($item['project'], $item['hash'], $e);
                    $failed++;
                }

                continue;
            }

            foreach ($chunk as $index => $item) {
                $vector = $response->embeddings[$index] ?? null;
                if (! is_array($vector) || $vector === []) {
                    $this->recordFailure(
                        $item['project'],
                        $item['hash'],
                        new \RuntimeException('Embedding provider returned an empty vector.'),
                    );
                    $failed++;

                    continue;
                }

                if ($this->storeIfUnchanged($item['project'], $item['hash'], $vector)) {
                    $succeeded++;
                } else {
                    $skipped++;
                }
            }
        }

        return compact('succeeded', 'failed', 'skipped');
    }

    /**
     * @param  list<float>  $vector
     */
    public function storeIfUnchanged(Project $project, string $expectedHash, array $vector): bool
    {
        $project->refresh();
        $project->loadMissing('tags');
        $currentHash = ProjectSearchDocument::hash($project);

        if ($currentHash !== $expectedHash) {
            return false;
        }

        ProjectEmbedding::query()->updateOrCreate(
            ['project_id' => $project->id],
            [
                'source_hash' => $expectedHash,
                'model' => $this->configuredModel(),
                'dimensions' => $this->configuredDimensions(),
                'embedding' => $vector,
                'embedded_at' => now(),
                'attempts' => 0,
                'last_error' => null,
                'failed_at' => null,
            ],
        );

        return true;
    }

    public function recordFailure(Project $project, string $sourceHash, Throwable $e): void
    {
        $existing = ProjectEmbedding::query()->firstOrNew(['project_id' => $project->id]);
        $attempts = ((int) $existing->attempts) + 1;

        $existing->fill([
            'source_hash' => $sourceHash,
            'model' => $existing->model ?: $this->configuredModel(),
            'dimensions' => $existing->dimensions ?: $this->configuredDimensions(),
            'embedding' => is_array($existing->embedding) ? $existing->embedding : [],
            'attempts' => $attempts,
            'last_error' => mb_substr($e->getMessage(), 0, 2000),
            'failed_at' => now(),
        ])->save();

        Log::warning('Project embedding failed', [
            'project_id' => $project->id,
            'attempts' => $attempts,
            'exception' => $e,
        ]);
    }

    /**
     * Embed a single query string. Returns null on failure.
     *
     * @return list<float>|null
     */
    public function embedQuery(string $query): ?array
    {
        $timeout = (int) config('ai.project_search.embedding_query_timeout', 8);

        try {
            $response = Embeddings::for([$query])
                ->dimensions($this->configuredDimensions())
                ->timeout($timeout)
                ->generate(model: $this->configuredModel());

            $vector = $response->first();

            return is_array($vector) && $vector !== [] ? $vector : null;
        } catch (Throwable $e) {
            Log::warning('Query embedding failed', ['exception' => $e]);

            return null;
        }
    }
}
