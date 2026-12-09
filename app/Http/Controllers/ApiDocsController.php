<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class ApiDocsController extends Controller
{
    public function __invoke(): View
    {
        $endpoint = url('/api/projects');

        $example = [
            'data' => [
                [
                    'slug' => 'comsol-vs-pyfem',
                    'url' => url('/projects/comsol-vs-pyfem'),
                    'title' => 'COMSOL vs PyFEM',
                    'summary' => 'This Bachelor project compares the open finite-element code PyFEM with ...',
                    'description' => 'Computational modelling plays a key role ...',
                    'type' => 'bachelor_thesis',
                    'project_number' => '25MOMREMM01',
                    'organization' => 'TU/e',
                    'image_url' => url('/storage/projects/example.png'),
                    'methods' => ['Numerical'],
                    'tags' => [],
                    'section' => [
                        'slug' => 'mechanics-of-materials',
                        'name' => 'Mechanics of Materials',
                    ],
                    'group' => [
                        'name' => 'Group Remmers',
                        'url' => 'https://www.jorisremmers.com',
                    ],
                    'supervisors' => [
                        [
                            'name' => 'Joris Remmers',
                            'email' => 'j.j.c.remmers@tue.nl',
                            'avatar_url' => url('/storage/avatars/example.jpg'),
                        ],
                    ],
                    'updated_at' => '2026-10-01T09:12:00+02:00',
                ],
            ],
        ];

        return view('api-docs.show', [
            'endpoint' => $endpoint,
            'curl' => "curl -H \"Authorization: Bearer YOUR_TOKEN\" \\\n  ".$endpoint,
            'exampleJson' => json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
    }
}
