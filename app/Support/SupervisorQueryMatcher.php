<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SupervisorQueryMatcher
{
    /**
     * @var list<string>
     */
    private const array TITLES = [
        'prof',
        'professor',
        'dr',
        'ir',
        'ing',
    ];

    /**
     * @var list<string>
     */
    private const array PARTICLES = [
        'van',
        'de',
        'den',
        'der',
        'ten',
        'ter',
        'von',
    ];

    /**
     * Words that indicate the user is looking for a person, not a topic.
     *
     * @var list<string>
     */
    private const array CUE_WORDS = [
        'supervised',
        'supervisor',
        'supervision',
        'prof',
        'professor',
        'dr',
        'by',
        'from',
    ];

    /**
     * Query filler that does not count as a topic when deciding weak matches.
     *
     * @var list<string>
     */
    private const array FILLER_WORDS = [
        'project',
        'projects',
        'thesis',
        'theses',
        'master',
        'bachelor',
        'phd',
        'research',
        'work',
        'looking',
        'for',
        'want',
        'with',
        'and',
        'the',
        'a',
        'an',
        'of',
        'in',
        'on',
        'at',
        'to',
        'me',
        'my',
        'i',
        'available',
        'open',
        'please',
        'show',
        'find',
        'about',
        'any',
        'all',
    ];

    /**
     * @param  Collection<int, Project>  $candidates
     * @return array{
     *     matched: bool,
     *     supervisor_names: list<string>,
     *     project_ids: list<int>,
     *     leftover_query: string
     * }
     */
    public function match(string $query, Collection $candidates): array
    {
        $empty = [
            'matched' => false,
            'supervisor_names' => [],
            'project_ids' => [],
            'leftover_query' => trim($query),
        ];

        $trimmed = trim($query);
        if ($trimmed === '' || $candidates->isEmpty()) {
            return $empty;
        }

        $queryTokens = $this->tokenizeName($trimmed);
        if ($queryTokens === []) {
            return $empty;
        }

        $queryTokenSet = array_fill_keys($queryTokens, true);
        $supervisors = $this->collectSupervisors($candidates);
        if ($supervisors === []) {
            return $empty;
        }

        $strong = [];
        $weak = [];

        foreach ($supervisors as $supervisor) {
            $parts = $supervisor['parts'];
            if ($parts === []) {
                continue;
            }

            $hitCount = 0;
            foreach ($parts as $part) {
                if (isset($queryTokenSet[$part])) {
                    $hitCount++;
                }
            }

            if ($hitCount === 0) {
                continue;
            }

            $isStrong = $hitCount >= 2 || ($hitCount === count($parts) && count($parts) === 1);
            if ($isStrong) {
                $strong[] = $supervisor;
            } elseif ($hitCount === 1) {
                $weak[] = $supervisor;
            }
        }

        $chosen = $strong;
        if ($chosen === []) {
            if (! $this->allowsWeakMatch($queryTokens, $weak)) {
                return $empty;
            }
            $chosen = $weak;
        }

        if ($chosen === []) {
            return $empty;
        }

        $projectIds = [];
        $names = [];
        $matchedNameParts = [];

        foreach ($chosen as $supervisor) {
            $names[] = $supervisor['display_name'];
            foreach ($supervisor['parts'] as $part) {
                $matchedNameParts[$part] = true;
            }
            foreach ($supervisor['project_ids'] as $projectId) {
                $projectIds[$projectId] = true;
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return [
            'matched' => true,
            'supervisor_names' => $names,
            'project_ids' => array_map('intval', array_keys($projectIds)),
            'leftover_query' => $this->leftoverQuery($trimmed, $matchedNameParts),
        ];
    }

    /**
     * @return list<string>
     */
    public function tokenizeName(string $value): array
    {
        $normalized = Str::lower(Str::ascii($value));
        $normalized = preg_replace('/\([^)]*\)/u', ' ', $normalized) ?? $normalized;
        $parts = preg_split('/[^a-z0-9]+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $drop = array_fill_keys([...self::TITLES, ...self::PARTICLES], true);
        $tokens = [];

        foreach ($parts as $part) {
            if (isset($drop[$part])) {
                continue;
            }
            if (mb_strlen($part) < 2) {
                continue;
            }
            $tokens[] = $part;
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @param  Collection<int, Project>  $candidates
     * @return list<array{display_name: string, parts: list<string>, project_ids: list<int>}>
     */
    private function collectSupervisors(Collection $candidates): array
    {
        /** @var array<string, array{display_name: string, parts: list<string>, project_ids: array<int, true>}> $byKey */
        $byKey = [];

        foreach ($candidates as $project) {
            $projectId = (int) $project->id;

            foreach ($project->supervisorLinks as $link) {
                $displayName = trim((string) $link->name);
                if ($displayName === '') {
                    continue;
                }

                $parts = $this->tokenizeName($displayName);
                if ($parts === []) {
                    continue;
                }

                $key = implode('|', $parts);
                if (! isset($byKey[$key])) {
                    $byKey[$key] = [
                        'display_name' => $displayName,
                        'parts' => $parts,
                        'project_ids' => [],
                    ];
                }

                $byKey[$key]['project_ids'][$projectId] = true;
            }
        }

        $result = [];
        foreach ($byKey as $entry) {
            $result[] = [
                'display_name' => $entry['display_name'],
                'parts' => $entry['parts'],
                'project_ids' => array_map('intval', array_keys($entry['project_ids'])),
            ];
        }

        return $result;
    }

    /**
     * @param  list<string>  $queryTokens
     * @param  list<array{display_name: string, parts: list<string>, project_ids: list<int>}>  $weak
     */
    private function allowsWeakMatch(array $queryTokens, array $weak): bool
    {
        if ($weak === []) {
            return false;
        }

        $cueSet = array_fill_keys(self::CUE_WORDS, true);
        foreach ($queryTokens as $token) {
            if (isset($cueSet[$token])) {
                return true;
            }
        }

        $weakParts = [];
        foreach ($weak as $supervisor) {
            foreach ($supervisor['parts'] as $part) {
                $weakParts[$part] = true;
            }
        }

        $filler = array_fill_keys([...self::FILLER_WORDS, ...self::CUE_WORDS, ...self::TITLES, ...self::PARTICLES], true);

        foreach ($queryTokens as $token) {
            if (isset($weakParts[$token]) || isset($filler[$token])) {
                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * @param  array<string, true>  $matchedNameParts
     */
    private function leftoverQuery(string $query, array $matchedNameParts): string
    {
        $drop = array_fill_keys([
            ...array_keys($matchedNameParts),
            ...self::CUE_WORDS,
            ...self::TITLES,
            ...self::PARTICLES,
            ...self::FILLER_WORDS,
        ], true);

        $normalized = Str::lower(Str::ascii($query));
        $normalized = preg_replace('/\([^)]*\)/u', ' ', $normalized) ?? $normalized;
        $parts = preg_split('/[^a-z0-9]+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $kept = [];
        foreach ($parts as $part) {
            if (isset($drop[$part])) {
                continue;
            }
            if (mb_strlen($part) < 2) {
                continue;
            }
            $kept[] = $part;
        }

        return implode(' ', $kept);
    }
}
