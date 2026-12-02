<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\ProjectHybridSearch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class SearchEval extends Command
{
    protected $signature = 'projects:search-eval
                            {--fixture= : Path to a JSON fixture of queries and expected title fragments}';

    protected $description = 'Evaluate hybrid search recall against a fixture of expected title fragments';

    public function handle(ProjectHybridSearch $hybridSearch): int
    {
        $fixturePath = $this->option('fixture')
            ?: base_path('tests/Fixtures/project_search_eval.json');

        if (! File::exists($fixturePath)) {
            $this->error("Fixture not found: {$fixturePath}");

            return Command::FAILURE;
        }

        $cases = json_decode(File::get($fixturePath), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($cases)) {
            $this->error('Fixture must be a JSON array.');

            return Command::FAILURE;
        }

        $candidates = Project::query()
            ->with(['types', 'tags', 'supervisorLinks.supervisor.group.section'])
            ->where('is_published', true)
            ->available()
            ->get();

        $passed = 0;
        $failed = 0;

        foreach ($cases as $index => $case) {
            $query = (string) ($case['query'] ?? '');
            $expected = array_values(array_filter(array_map('strval', $case['expected_title_fragments'] ?? [])));
            $type = $case['type'] ?? 'master_thesis';

            $scoped = $candidates->filter(
                fn (Project $project) => $project->types->contains(fn ($t) => $t->slug === $type)
            )->values();

            $result = $hybridSearch->search($query, $scoped, allowSemantic: false);
            $ids = $result['criteria']->projectIds;
            $titles = $scoped
                ->whereIn('id', $ids)
                ->pluck('name')
                ->all();

            $missing = [];
            foreach ($expected as $fragment) {
                $found = collect($titles)->contains(
                    fn (string $title) => str_contains(mb_strtolower($title), mb_strtolower($fragment))
                );
                if (! $found) {
                    $missing[] = $fragment;
                }
            }

            if ($missing === []) {
                $passed++;
                $this->info(sprintf('[%d] PASS “%s” (%d results)', $index + 1, $query, count($ids)));
            } else {
                $failed++;
                $this->error(sprintf(
                    '[%d] FAIL “%s” missing: %s',
                    $index + 1,
                    $query,
                    implode(', ', $missing),
                ));
            }
        }

        $this->newLine();
        $this->info("Passed {$passed}, failed {$failed}.");

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
