<?php

namespace App\Services;

use App\Data\SmartSearchCriteria;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Ai\Embeddings;

class ProjectSmartSearchService
{
    public function __construct(
        private ProjectHybridSearch $hybridSearch,
    ) {}

    /**
     * @param  Collection<int, Project>  $candidates
     * @param  array{name: string, slug: string, section_slugs: list<string>}|null  $selectedDivision
     * @return array{
     *     criteria: ?SmartSearchCriteria,
     *     summary: ?string,
     *     error: ?string,
     *     used_semantic: bool,
     *     debug: ?array<string, mixed>
     * }
     */
    public function interpret(
        string $userQuery,
        ?array $selectedDivision,
        ?string $thesisType,
        Collection $candidates,
        array $filters = [],
        ?string $rateLimitKey = null,
    ): array {
        $trimmed = trim($userQuery);
        if ($trimmed === '') {
            return [
                'criteria' => null,
                'summary' => null,
                'error' => null,
                'used_semantic' => false,
                'debug' => null,
            ];
        }

        if (! $this->shouldCacheInterpretation()) {
            return $this->interpretUncached($trimmed, $candidates, $rateLimitKey);
        }

        $cacheKey = $this->interpretCacheKey($trimmed, $selectedDivision, $thesisType, $candidates, $filters);
        $ttl = (int) config('ai.project_search.cache_ttl', 21600);

        $cached = Cache::remember(
            $cacheKey,
            $ttl,
            fn () => $this->serializeInterpretResult(
                $this->interpretUncached($trimmed, $candidates, $rateLimitKey)
            ),
        );

        return $this->deserializeInterpretResult($cached);
    }

    /**
     * @param  Collection<int, Project>  $candidates
     * @return array{
     *     criteria: ?SmartSearchCriteria,
     *     summary: ?string,
     *     error: ?string,
     *     used_semantic: bool,
     *     debug: ?array<string, mixed>
     * }
     */
    private function interpretUncached(
        string $trimmed,
        Collection $candidates,
        ?string $rateLimitKey,
    ): array {
        if ($candidates->isEmpty()) {
            $criteria = new SmartSearchCriteria(
                summaryForUser: 'No available projects in this scope to search.',
            );

            return [
                'criteria' => $criteria,
                'summary' => $criteria->summaryForUser,
                'error' => null,
                'used_semantic' => false,
                'debug' => null,
            ];
        }

        $allowSemantic = true;
        $rateLimitError = null;

        if ($rateLimitKey !== null && ! Embeddings::isFaked()) {
            $allowed = RateLimiter::attempt($rateLimitKey, 20, fn () => true, 60);
            if ($allowed === false) {
                $allowSemantic = false;
                $rateLimitError = 'Too many semantic searches from your network. Showing keyword matches.';
            }
        }

        if (! filled(config('ai.providers.openai.key')) && ! Embeddings::isFaked()) {
            $allowSemantic = false;
            $rateLimitError = $rateLimitError
                ?? 'Semantic search is not configured. Showing keyword matches.';
        }

        $result = $this->hybridSearch->search($trimmed, $candidates, $allowSemantic);

        $error = $result['error'] ?? $rateLimitError;
        if ($rateLimitError !== null && $result['error'] !== null) {
            $error = $rateLimitError;
        }

        return [
            'criteria' => $result['criteria'],
            'summary' => $result['criteria']->summaryForUser,
            'error' => $error,
            'used_semantic' => $result['used_semantic'],
            'debug' => $result['debug'],
        ];
    }

    /**
     * @param  Collection<int, Project>  $candidates
     * @param  array{name: string, slug: string, section_slugs: list<string>}|null  $selectedDivision
     * @param  array<string, mixed>  $filters
     */
    private function interpretCacheKey(
        string $query,
        ?array $selectedDivision,
        ?string $thesisType,
        Collection $candidates,
        array $filters,
    ): string {
        $normalizedFilters = [];
        foreach (['type', 'section', 'supervisor', 'group'] as $filter) {
            $value = $filters[$filter] ?? null;
            $normalizedFilters[$filter] = ($value === null || $value === '') ? '_' : (string) $value;
        }

        $divisionKey = $selectedDivision !== null
            ? ($selectedDivision['slug'] ?? '_').':'.implode(',', $selectedDivision['section_slugs'] ?? [])
            : '_';

        $candidateFingerprint = hash(
            'xxh128',
            $candidates->pluck('id')->sort()->values()->implode(','),
        );

        $payload = json_encode([
            'v' => 2,
            'q' => mb_strtolower($query),
            'thesis_type' => $thesisType ?? 'master_thesis',
            'division' => $divisionKey,
            'filters' => $normalizedFilters,
            'candidates' => $candidateFingerprint,
            'embedding_model' => config('ai.project_search.embedding_model', 'text-embedding-3-small'),
            'embedding_dimensions' => (int) config('ai.project_search.embedding_dimensions', 1536),
        ], JSON_THROW_ON_ERROR);

        return 'project-smart-search:'.hash('xxh128', $payload);
    }

    private function shouldCacheInterpretation(): bool
    {
        if (! config('ai.project_search.cache_enabled', true)) {
            return false;
        }

        if (config('app.debug')) {
            return false;
        }

        if (Embeddings::isFaked()) {
            return false;
        }

        return true;
    }

    /**
     * @param  array{
     *     criteria: ?SmartSearchCriteria,
     *     summary: ?string,
     *     error: ?string,
     *     used_semantic: bool,
     *     debug: ?array<string, mixed>
     * }  $result
     * @return array{criteria: ?array<string, mixed>, summary: ?string, error: ?string, used_semantic: bool}
     */
    private function serializeInterpretResult(array $result): array
    {
        $criteria = $result['criteria'];

        return [
            'criteria' => $criteria !== null ? $this->criteriaToArray($criteria) : null,
            'summary' => $result['summary'],
            'error' => $result['error'],
            'used_semantic' => (bool) ($result['used_semantic'] ?? false),
        ];
    }

    /**
     * @param  array{criteria: ?array<string, mixed>, summary: ?string, error: ?string, used_semantic?: bool}  $cached
     * @return array{
     *     criteria: ?SmartSearchCriteria,
     *     summary: ?string,
     *     error: ?string,
     *     used_semantic: bool,
     *     debug: null
     * }
     */
    private function deserializeInterpretResult(array $cached): array
    {
        $criteriaData = $cached['criteria'] ?? null;

        return [
            'criteria' => is_array($criteriaData)
                ? new SmartSearchCriteria(
                    projectIds: array_values(array_map('intval', $criteriaData['project_ids'] ?? [])),
                    summaryForUser: $criteriaData['summary_for_user'] ?? null,
                    projectReasons: collect($criteriaData['project_reasons'] ?? [])
                        ->mapWithKeys(fn ($reason, $id) => [(int) $id => (string) $reason])
                        ->all(),
                )
                : null,
            'summary' => $cached['summary'] ?? null,
            'error' => $cached['error'] ?? null,
            'used_semantic' => (bool) ($cached['used_semantic'] ?? false),
            'debug' => null,
        ];
    }

    public function applyToQuery(Builder $query, SmartSearchCriteria $criteria): void
    {
        if ($criteria->isEmpty()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn('projects.id', $criteria->projectIds);
    }

    /**
     * @param  Collection<int, Project>  $projects
     */
    public function orderProjects(Collection $projects, SmartSearchCriteria $criteria): Collection
    {
        if ($criteria->projectIds === []) {
            return $projects;
        }

        $order = array_flip($criteria->projectIds);

        return $projects
            ->sortBy(fn (Project $project) => $order[$project->id] ?? PHP_INT_MAX)
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function criteriaToArray(SmartSearchCriteria $criteria): array
    {
        return [
            'project_ids' => $criteria->projectIds,
            'project_reasons' => $criteria->projectReasons,
            'summary_for_user' => $criteria->summaryForUser,
        ];
    }
}
