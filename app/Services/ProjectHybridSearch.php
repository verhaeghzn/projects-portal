<?php

namespace App\Services;

use App\Data\SmartSearchCriteria;
use App\Models\Project;
use App\Models\ProjectEmbedding;
use App\Models\TagCategory;
use App\Models\User;
use App\Support\ProjectSearchDocument;
use App\Support\SupervisorQueryMatcher;
use Illuminate\Support\Collection;

class ProjectHybridSearch
{
    private const int MIN_TOKEN_LENGTH = 2;

    private const int MAX_TOKEN_LENGTH = 40;

    private const int MAX_TOKENS = 12;

    public function __construct(
        private ProjectEmbeddingService $embeddingService,
        private SupervisorQueryMatcher $supervisorMatcher,
    ) {}

    /**
     * @param  Collection<int, Project>  $candidates
     * @return array{
     *     criteria: SmartSearchCriteria,
     *     used_semantic: bool,
     *     error: ?string,
     *     debug: ?array<string, mixed>
     * }
     */
    public function search(string $query, Collection $candidates, bool $allowSemantic = true): array
    {
        $trimmed = trim($query);

        if ($trimmed === '' || $candidates->isEmpty()) {
            return [
                'criteria' => new SmartSearchCriteria(
                    summaryForUser: $candidates->isEmpty()
                        ? 'No available projects in this scope to search.'
                        : 'No searchable terms found in your query.',
                ),
                'used_semantic' => false,
                'error' => null,
                'debug' => null,
            ];
        }

        $supervisorMatch = $this->supervisorMatcher->match($trimmed, $candidates);
        $searchPool = $candidates;
        $rankingQuery = $trimmed;

        if ($supervisorMatch['matched']) {
            $matchedIds = array_fill_keys($supervisorMatch['project_ids'], true);
            $searchPool = $candidates
                ->filter(fn (Project $project) => isset($matchedIds[(int) $project->id]))
                ->values();
            $rankingQuery = $supervisorMatch['leftover_query'];
        }

        $keywordRanks = [];
        $semanticRanks = [];
        $usedSemantic = false;
        $error = null;

        if ($rankingQuery !== '') {
            $keywordRanks = $this->keywordRanks($rankingQuery, $searchPool);

            if ($allowSemantic) {
                $queryVector = $this->embeddingService->embedQuery($rankingQuery);
                if ($queryVector === null) {
                    $error = 'Semantic search is temporarily unavailable. Showing keyword matches.';
                } else {
                    $semanticRanks = $this->semanticRanks($queryVector, $searchPool);
                    $usedSemantic = $semanticRanks !== [];
                }
            }
        }

        $fusedIds = $this->fuseRanks($keywordRanks, $semanticRanks);

        if ($fusedIds === [] && $keywordRanks !== []) {
            $fusedIds = array_keys($keywordRanks);
            usort($fusedIds, fn (int $a, int $b) => $keywordRanks[$b] <=> $keywordRanks[$a]);
        }

        if ($supervisorMatch['matched']) {
            $ordered = array_fill_keys($fusedIds, true);
            foreach ($supervisorMatch['project_ids'] as $projectId) {
                if (! isset($ordered[$projectId])) {
                    $fusedIds[] = $projectId;
                    $ordered[$projectId] = true;
                }
            }
        }

        $summary = $supervisorMatch['matched']
            ? $this->summaryForSupervisorMatch(count($fusedIds), $supervisorMatch['supervisor_names'])
            : $this->summaryForCount(count($fusedIds), $trimmed);

        $criteria = new SmartSearchCriteria(
            projectIds: $fusedIds,
            summaryForUser: $summary,
        );

        return [
            'criteria' => $criteria,
            'used_semantic' => $usedSemantic,
            'error' => $error,
            'debug' => config('app.debug') ? [
                'keyword_ranks' => $keywordRanks,
                'semantic_ranks' => $semanticRanks,
                'fused_ids' => $fusedIds,
                'supervisor_match' => $supervisorMatch['matched'] ? [
                    'names' => $supervisorMatch['supervisor_names'],
                    'project_ids' => $supervisorMatch['project_ids'],
                    'leftover_query' => $supervisorMatch['leftover_query'],
                ] : null,
                'embedding_model' => $this->embeddingService->configuredModel(),
                'embedding_dimensions' => $this->embeddingService->configuredDimensions(),
            ] : null,
        ];
    }

    /**
     * @param  Collection<int, Project>  $candidates
     * @return array<int, float> project_id => score
     */
    public function keywordRanks(string $query, Collection $candidates): array
    {
        $tokens = $this->tokenize($query);
        if ($tokens === []) {
            return [];
        }

        $scores = [];

        foreach ($candidates as $project) {
            $score = $this->keywordScore($project, $tokens);
            if ($score > 0) {
                $scores[(int) $project->id] = $score;
            }
        }

        arsort($scores);

        return $scores;
    }

    /**
     * @param  list<float>  $queryVector
     * @param  Collection<int, Project>  $candidates
     * @return array<int, float> project_id => cosine similarity
     */
    public function semanticRanks(array $queryVector, Collection $candidates): array
    {
        $candidateIds = $candidates->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($candidateIds === []) {
            return [];
        }

        $model = $this->embeddingService->configuredModel();
        $dimensions = $this->embeddingService->configuredDimensions();
        $topK = max(1, (int) config('ai.project_search.semantic_top_k', 40));
        $hashById = [];

        foreach ($candidates as $project) {
            $hashById[(int) $project->id] = ProjectSearchDocument::hash($project);
        }

        $best = [];

        foreach (array_chunk($candidateIds, 50) as $chunkIds) {
            $rows = ProjectEmbedding::query()
                ->whereIn('project_id', $chunkIds)
                ->where('model', $model)
                ->where('dimensions', $dimensions)
                ->get(['project_id', 'source_hash', 'embedding']);

            foreach ($rows as $row) {
                $projectId = (int) $row->project_id;
                $expectedHash = $hashById[$projectId] ?? null;
                if ($expectedHash === null || $row->source_hash !== $expectedHash) {
                    continue;
                }

                $vector = $row->embedding;
                if (! is_array($vector) || $vector === []) {
                    continue;
                }

                $similarity = $this->cosineSimilarity($queryVector, $vector);
                if ($similarity <= 0) {
                    continue;
                }

                $best[$projectId] = $similarity;
            }
        }

        arsort($best);

        return array_slice($best, 0, $topK, true);
    }

    /**
     * @param  array<int, float>  $keywordRanks
     * @param  array<int, float>  $semanticRanks
     * @return list<int>
     */
    public function fuseRanks(array $keywordRanks, array $semanticRanks): array
    {
        $k = max(1, (int) config('ai.project_search.rrf_k', 60));
        $scores = [];

        $keywordOrder = array_keys($keywordRanks);
        foreach ($keywordOrder as $rank => $projectId) {
            $scores[$projectId] = ($scores[$projectId] ?? 0) + (1 / ($k + $rank + 1));
        }

        $semanticOrder = array_keys($semanticRanks);
        foreach ($semanticOrder as $rank => $projectId) {
            $scores[$projectId] = ($scores[$projectId] ?? 0) + (1 / ($k + $rank + 1));
        }

        arsort($scores);

        return array_map('intval', array_keys($scores));
    }

    /**
     * @return list<string>
     */
    public function tokenize(string $query): array
    {
        $parts = preg_split('/\s+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokens = [];

        foreach ($parts as $part) {
            $normalized = preg_replace('/[^a-z0-9\-]+/u', '', $part) ?? '';
            $len = mb_strlen($normalized);
            if ($len < self::MIN_TOKEN_LENGTH || $len > self::MAX_TOKEN_LENGTH) {
                continue;
            }

            $tokens[] = $normalized;
            if (count($tokens) >= self::MAX_TOKENS) {
                break;
            }
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @param  list<string>  $tokens
     */
    private function keywordScore(Project $project, array $tokens): float
    {
        $title = mb_strtolower((string) $project->name);
        $short = mb_strtolower((string) $project->short_description);
        $body = mb_strtolower(ProjectSearchDocument::plainTextContent($project->richtext_content));

        $nature = $project->tags
            ->where('category', TagCategory::Nature)
            ->pluck('name')
            ->implode(' ');
        $focus = $project->tags
            ->where('category', TagCategory::Focus)
            ->pluck('name')
            ->implode(' ');
        $tags = mb_strtolower(trim($nature.' '.$focus));

        $sections = [];
        $groups = [];
        $supervisorNames = [];
        foreach ($project->supervisorLinks as $link) {
            $supervisorName = trim((string) $link->name);
            if ($supervisorName !== '') {
                $supervisorNames[] = $supervisorName;
            }

            if ($link->supervisor_type !== User::class || ! $link->supervisor?->group) {
                continue;
            }
            $group = $link->supervisor->group;
            $groups[] = $group->name;
            if ($group->section) {
                $sections[] = $group->section->name;
            }
        }
        $sectionText = mb_strtolower(implode(' ', array_unique($sections)));
        $groupText = mb_strtolower(implode(' ', array_unique($groups)));
        $supervisorText = mb_strtolower(implode(' ', array_unique($supervisorNames)));

        $score = 0.0;
        $matchedAny = false;

        foreach ($tokens as $token) {
            $tokenScore = 0.0;
            if ($this->containsToken($title, $token)) {
                $tokenScore = max($tokenScore, 5.0);
            }
            if ($this->containsToken($supervisorText, $token)) {
                $tokenScore = max($tokenScore, 4.0);
            }
            if ($this->containsToken($short, $token) || $this->containsToken($body, $token)) {
                $tokenScore = max($tokenScore, 2.0);
            }
            if ($this->containsToken($tags, $token)) {
                $tokenScore = max($tokenScore, 1.5);
            }
            if ($this->containsToken($sectionText, $token) || $this->containsToken($groupText, $token)) {
                $tokenScore = max($tokenScore, 3.0);
            }

            if ($tokenScore > 0) {
                $matchedAny = true;
                $score += $tokenScore;
            }
        }

        return $matchedAny ? $score : 0.0;
    }

    private function containsToken(string $haystack, string $token): bool
    {
        if ($haystack === '' || $token === '') {
            return false;
        }

        return (bool) preg_match('/(?:^|[^a-z0-9])'.preg_quote($token, '/').'(?:[^a-z0-9]|$)/u', $haystack);
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    public function cosineSimilarity(array $a, array $b): float
    {
        $count = min(count($a), count($b));
        if ($count === 0) {
            return 0.0;
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        for ($i = 0; $i < $count; $i++) {
            $av = (float) $a[$i];
            $bv = (float) $b[$i];
            $dot += $av * $bv;
            $normA += $av * $av;
            $normB += $bv * $bv;
        }

        if ($normA <= 0.0 || $normB <= 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($normA) * sqrt($normB));
    }

    public function summaryForCount(int $count, string $query): string
    {
        if ($count === 0) {
            return 'No matching projects found for “'.$query.'”.';
        }

        if ($count === 1) {
            return 'Found 1 project matching “'.$query.'”.';
        }

        return 'Found '.$count.' projects matching “'.$query.'”.';
    }

    /**
     * @param  list<string>  $names
     */
    public function summaryForSupervisorMatch(int $count, array $names): string
    {
        $label = $this->formatSupervisorNames($names);

        if ($count === 0) {
            return 'No available projects supervised by '.$label.'.';
        }

        if ($count === 1) {
            return 'Showing 1 project supervised by '.$label.'.';
        }

        return 'Showing '.$count.' projects supervised by '.$label.'.';
    }

    /**
     * @param  list<string>  $names
     */
    private function formatSupervisorNames(array $names): string
    {
        $names = array_values(array_filter($names, fn (string $name) => $name !== ''));
        if ($names === []) {
            return 'the matched supervisor';
        }

        if (count($names) === 1) {
            return $names[0];
        }

        if (count($names) === 2) {
            return $names[0].' or '.$names[1];
        }

        $last = array_pop($names);

        return implode(', ', $names).', or '.$last;
    }
}
