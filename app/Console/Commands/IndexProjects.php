<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Models\ProjectSearchLog;
use App\Services\ProjectEmbeddingService;
use App\Support\ProjectSearchDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Laravel\Ai\Embeddings;

class IndexProjects extends Command
{
    protected $signature = 'projects:index
                            {--limit=25 : Maximum number of projects to process}
                            {--status : Print indexed, pending, and failed counts without embedding}';

    protected $description = 'Index published available projects for hybrid search embeddings';

    public function handle(ProjectEmbeddingService $embeddingService): int
    {
        if ($this->option('status')) {
            return $this->printStatus($embeddingService);
        }

        if (! filled(config('ai.providers.openai.key')) && ! Embeddings::isFaked()) {
            $this->warn('OPENAI_API_KEY is not configured; skipping project indexing.');

            return Command::SUCCESS;
        }

        $lock = Cache::lock('projects:index', 600);
        if (! $lock->get()) {
            $this->info('Another projects:index run is active.');
            $this->appendRunLog('skipped: another run is active');

            return Command::SUCCESS;
        }

        try {
            return $this->runIndex($embeddingService);
        } finally {
            $lock->release();
        }
    }

    private function runIndex(ProjectEmbeddingService $embeddingService): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $model = $embeddingService->configuredModel();
        $dimensions = $embeddingService->configuredDimensions();

        $candidates = Project::query()
            ->with(['tags', 'embedding'])
            ->where('is_published', true)
            ->available()
            ->orderBy('id')
            ->get()
            ->filter(function (Project $project) use ($embeddingService) {
                $hash = ProjectSearchDocument::hash($project);

                return ! $embeddingService->isCurrent($project->embedding, $hash)
                    && ! $embeddingService->isInBackoff($project->embedding, $hash);
            })
            ->take($limit)
            ->values();

        if ($candidates->isEmpty()) {
            $this->info('No projects need embedding.');
            $this->pruneSearchLogs();
            $status = $this->statusCounts($embeddingService);
            $this->appendRunLog(sprintf(
                'indexed=%d pending=%d failed=%d succeeded=0 failed_run=0 skipped=0',
                $status['indexed'],
                $status['pending'],
                $status['failed'],
            ));

            return Command::SUCCESS;
        }

        $this->info("Indexing up to {$candidates->count()} project(s) with {$model} ({$dimensions}d)...");

        $result = $embeddingService->embedBatch($candidates);
        $this->pruneSearchLogs();
        $status = $this->statusCounts($embeddingService);

        $this->newLine();
        $this->info(sprintf(
            'Done. Succeeded %d, failed %d, skipped %d. Indexed %d, pending %d, failed %d.',
            $result['succeeded'],
            $result['failed'],
            $result['skipped'],
            $status['indexed'],
            $status['pending'],
            $status['failed'],
        ));

        $this->appendRunLog(sprintf(
            'indexed=%d pending=%d failed=%d succeeded=%d failed_run=%d skipped=%d',
            $status['indexed'],
            $status['pending'],
            $status['failed'],
            $result['succeeded'],
            $result['failed'],
            $result['skipped'],
        ));

        return $result['failed'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    private function printStatus(ProjectEmbeddingService $embeddingService): int
    {
        $status = $this->statusCounts($embeddingService);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Indexed', $status['indexed']],
                ['Pending', $status['pending']],
                ['Failed', $status['failed']],
            ],
        );

        return Command::SUCCESS;
    }

    /**
     * @return array{indexed: int, pending: int, failed: int}
     */
    private function statusCounts(ProjectEmbeddingService $embeddingService): array
    {
        $model = $embeddingService->configuredModel();
        $dimensions = $embeddingService->configuredDimensions();

        $projects = Project::query()
            ->with(['tags', 'embedding'])
            ->where('is_published', true)
            ->available()
            ->get();

        $indexed = 0;
        $pending = 0;
        $failed = 0;

        foreach ($projects as $project) {
            $hash = ProjectSearchDocument::hash($project);
            $embedding = $project->embedding;

            if ($embeddingService->isCurrent($embedding, $hash)) {
                $indexed++;

                continue;
            }

            $pending++;

            if ($embedding !== null
                && $embedding->failed_at !== null
                && $embedding->source_hash === $hash
                && $embedding->model === $model
                && (int) $embedding->dimensions === $dimensions) {
                $failed++;
            }
        }

        return compact('indexed', 'pending', 'failed');
    }

    private function pruneSearchLogs(): void
    {
        $days = max(1, (int) config('ai.project_search.search_log_retention_days', 120));

        ProjectSearchLog::query()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();
    }

    private function appendRunLog(string $message): void
    {
        $path = storage_path('logs/project-index.log');
        File::ensureDirectoryExists(dirname($path));
        File::append($path, '['.now()->toDateTimeString().'] '.$message.PHP_EOL);
    }
}
