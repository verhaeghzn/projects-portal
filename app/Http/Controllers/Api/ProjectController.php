<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Support\ProjectsApiCache;
use Illuminate\Http\JsonResponse;

class ProjectController extends Controller
{
    public function index(): JsonResponse
    {
        $payload = ProjectsApiCache::remember(function (): array {
            $projects = Project::query()
                ->where('is_published', true)
                ->available()
                ->with([
                    'types',
                    'organization',
                    'tags',
                    'supervisorLinks.supervisor.group.section',
                ])
                ->orderBy('name')
                ->get();

            return [
                'data' => ProjectResource::payloadsFor($projects),
            ];
        });

        return response()->json($payload);
    }
}
