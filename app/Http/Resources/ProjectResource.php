<?php

namespace App\Http\Resources;

use App\Models\Project;
use App\Models\ProjectSupervisor;
use App\Models\TagCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * JSON shape of one open project for machine-to-machine clients.
 *
 * A project offered as both a bachelor and a master thesis is emitted twice,
 * once for each type, so a client filtering on `type` still receives it.
 */
class ProjectResource extends JsonResource
{
    /**
     * @param  Collection<int, Project>  $projects
     * @return list<array<string, mixed>>
     */
    public static function payloadsFor(Collection $projects): array
    {
        return $projects
            ->flatMap(fn (Project $project) => (new static($project))->payloads())
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function payloads(): array
    {
        $types = $this->thesisTypes();

        if ($types === []) {
            $types = [null];
        }

        return array_map(fn (?string $type) => $this->payload($type), $types);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->payload($this->thesisTypes()[0] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(?string $type): array
    {
        $section = $this->section;
        $group = $this->group;

        return [
            'slug' => $this->slug,
            'url' => route('projects.show', $this->resource),
            'title' => $this->name,
            'summary' => $this->short_description,
            'description' => $this->plainText($this->richtext_content),
            'type' => $type,
            'project_number' => $this->project_number,
            'organization' => $this->organization?->name,
            'image_url' => $this->publicFileUrl($this->featured_image),
            'methods' => $this->tagNames(TagCategory::Nature),
            'tags' => $this->tagNames(TagCategory::Focus),
            'section' => $section ? [
                'slug' => $section->slug,
                'name' => $section->name,
            ] : null,
            'group' => $group ? [
                'name' => $group->name,
                'url' => $group->external_url,
            ] : null,
            'supervisors' => $this->supervisorLinks->map(fn (ProjectSupervisor $link) => [
                'name' => $link->name,
                'email' => $link->supervisor?->email,
                'avatar_url' => $this->publicFileUrl($link->supervisor?->avatar_url),
            ])->values()->all(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<string>
     */
    private function thesisTypes(): array
    {
        $present = $this->types->pluck('slug');
        $types = [];

        foreach (['bachelor_thesis', 'master_thesis'] as $slug) {
            if ($present->contains($slug)) {
                $types[] = $slug;
            }
        }

        return $types;
    }

    /**
     * @return list<string>
     */
    private function tagNames(TagCategory $category): array
    {
        return $this->tags
            ->where('category', $category)
            ->pluck('name')
            ->values()
            ->all();
    }

    private function publicFileUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }

    private function plainText(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        $text = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", $html) ?? $html;
        $text = preg_replace('/<\/(p|div|h[1-6]|li|blockquote|tr)>/i', "\n", $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        $text = trim($text);

        return $text === '' ? null : $text;
    }
}
