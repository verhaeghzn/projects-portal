<?php

namespace App\Support;

use App\Models\Project;
use App\Models\TagCategory;

class ProjectSearchDocument
{
    private const int MAX_DESCRIPTION_CHARS = 8000;

    public static function for(Project $project): string
    {
        $project->loadMissing('tags');

        $parts = array_filter([
            trim((string) $project->name),
            trim((string) $project->short_description),
            self::plainTextContent($project->richtext_content),
        ], fn (string $part) => $part !== '');

        $methods = $project->tags
            ->where('category', TagCategory::Nature)
            ->pluck('name')
            ->filter(fn ($name) => filled($name))
            ->values()
            ->all();

        if ($methods !== []) {
            $parts[] = 'Methods: '.implode(', ', $methods);
        }

        return implode("\n\n", $parts);
    }

    public static function hash(Project $project): string
    {
        return hash('sha256', self::for($project));
    }

    public static function plainTextContent(?string $html): string
    {
        if (blank($html)) {
            return '';
        }

        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? '';

        return mb_substr($text, 0, self::MAX_DESCRIPTION_CHARS);
    }
}
