<?php

use App\Models\Project;
use App\Models\ProjectEmbedding;
use App\Models\ProjectSearchLog;
use App\Models\ProjectSupervisor;
use App\Models\ProjectType;
use App\Models\User;
use App\Support\ProjectSearchDocument;
use Laravel\Ai\Embeddings;

beforeEach(function () {
    seedTestData();
});

function attachThesisType($project, string $slug = 'master_thesis'): void
{
    $type = ProjectType::where('slug', $slug)->first();
    $project->types()->sync([$type->id]);
}

function storeCurrentEmbedding(Project $project, array $vector): void
{
    $project->loadMissing('tags');

    ProjectEmbedding::query()->updateOrCreate(
        ['project_id' => $project->id],
        [
            'source_hash' => ProjectSearchDocument::hash($project),
            'model' => config('ai.project_search.embedding_model', 'text-embedding-3-small'),
            'dimensions' => (int) config('ai.project_search.embedding_dimensions', 1536),
            'embedding' => $vector,
            'embedded_at' => now(),
            'attempts' => 0,
            'last_error' => null,
            'failed_at' => null,
        ],
    );
}

test('keyword search returns every project whose title contains robotic manipulation', function () {
    createSupervisor();

    $matches = [];
    for ($i = 1; $i <= 6; $i++) {
        $project = createProject([
            'name' => "Robotic Manipulation task {$i}",
            'short_description' => 'Robot arm work',
            'richtext_content' => '<p>Contact-rich manipulation.</p>',
            'is_published' => true,
        ]);
        attachThesisType($project);
        $matches[] = $project;
    }

    $other = createProject([
        'name' => 'Steel fatigue study',
        'short_description' => 'Metal experiments',
        'richtext_content' => '<p>Experimental fatigue testing.</p>',
        'is_published' => true,
    ]);
    attachThesisType($other);

    Embeddings::fake(function () {
        throw new RuntimeException('Skip semantic for keyword-floor assertion');
    });

    $response = $this->get('/projects?q='.rawurlencode('robotic manipulation').'&type=master_thesis');

    $response->assertStatus(200);
    foreach ($matches as $project) {
        $response->assertSee($project->name, false);
    }
    $response->assertDontSee('Steel fatigue study', false);
    $response->assertSee('Found 6 projects', false);
});

test('semantic neighbor appears for paraphrase while unrelated project does not', function () {
    createSupervisor();

    $dimensions = 8;
    $queryVector = array_fill(0, $dimensions, 0.0);
    $queryVector[0] = 1.0;
    $nearVector = array_fill(0, $dimensions, 0.0);
    $nearVector[0] = 0.95;
    $nearVector[1] = 0.05;
    $farVector = array_fill(0, $dimensions, 0.0);
    $farVector[1] = 1.0;

    config([
        'ai.project_search.embedding_dimensions' => $dimensions,
    ]);

    $grasping = createProject([
        'name' => 'Bimanual grasping policies',
        'short_description' => 'Learning contact-rich grasps',
        'richtext_content' => '<p>Dual-arm grasping without the word manipulation.</p>',
        'is_published' => true,
    ]);
    attachThesisType($grasping);
    storeCurrentEmbedding($grasping, $nearVector);

    $steel = createProject([
        'name' => 'Steel fatigue study',
        'short_description' => 'Metal experiments',
        'richtext_content' => '<p>Experimental fatigue testing on steel specimens.</p>',
        'is_published' => true,
    ]);
    attachThesisType($steel);
    storeCurrentEmbedding($steel, $farVector);

    Embeddings::fake([
        [$queryVector],
    ]);

    $response = $this->get('/projects?q='.rawurlencode('robotic manipulation').'&type=master_thesis');

    $response->assertStatus(200);
    $response->assertSee('Bimanual grasping policies', false);
    $response->assertDontSee('Steel fatigue study', false);
});

test('newly published keyword match appears before embedding exists', function () {
    createSupervisor();

    $project = createProject([
        'name' => 'EBSD of dual-phase steel',
        'short_description' => 'Electron backscatter diffraction',
        'richtext_content' => '<p>Map crystallographic orientation with EBSD.</p>',
        'is_published' => true,
    ]);
    attachThesisType($project);

    Embeddings::fake(function () {
        throw new RuntimeException('Provider unavailable');
    });

    $response = $this->get('/projects?q=EBSD&type=master_thesis');

    $response->assertStatus(200);
    $response->assertSee('EBSD of dual-phase steel', false);
    $response->assertSee('Semantic search is temporarily unavailable', false);

    expect(ProjectSearchLog::query()->where('query', 'EBSD')->exists())->toBeTrue();
});

test('unpublished and taken projects never appear in search results', function () {
    createSupervisor();

    $visible = createProject([
        'name' => 'Available robotics project',
        'short_description' => 'Robotics work',
        'is_published' => true,
    ]);
    attachThesisType($visible);

    $draft = createProject([
        'name' => 'Draft robotics project',
        'short_description' => 'Robotics work',
        'is_published' => false,
    ]);
    attachThesisType($draft);

    $taken = createProject([
        'name' => 'Taken robotics project',
        'short_description' => 'Robotics work',
        'student_name' => 'Ada Lovelace',
        'student_email' => 'ada@example.test',
        'is_published' => true,
    ]);
    attachThesisType($taken);

    Embeddings::fake([
        [Embeddings::fakeEmbedding(8)],
    ]);

    $response = $this->get('/projects?q=robotics&type=master_thesis');

    $response->assertStatus(200);
    $response->assertSee('Available robotics project', false);
    $response->assertDontSee('Draft robotics project', false);
    $response->assertDontSee('Taken robotics project', false);
});

test('search scopes candidates to bachelor thesis type', function () {
    createSupervisor();

    $bachelor = createProject([
        'name' => 'Bachelor additive manufacturing',
        'short_description' => '3D printing for undergraduates',
        'is_published' => true,
    ]);
    attachThesisType($bachelor, 'bachelor_thesis');

    $master = createProject([
        'name' => 'Master additive manufacturing',
        'short_description' => '3D printing for graduates',
        'is_published' => true,
    ]);
    attachThesisType($master, 'master_thesis');

    Embeddings::fake([
        [Embeddings::fakeEmbedding(8)],
    ]);

    $response = $this->get('/projects?q='.rawurlencode('3D printing').'&type=bachelor_thesis');

    $response->assertStatus(200);
    $response->assertSee('Bachelor additive manufacturing', false);
    $response->assertDontSee('Master additive manufacturing', false);
});

test('AI token matches as a whole word in titles', function () {
    createSupervisor();

    $ai = createProject([
        'name' => 'AI for soft robotics',
        'short_description' => 'Learning controllers',
        'is_published' => true,
    ]);
    attachThesisType($ai);

    $other = createProject([
        'name' => 'Fairness in materials testing',
        'short_description' => 'Contains AI inside a longer word? No',
        'richtext_content' => '<p>Said.</p>',
        'is_published' => true,
    ]);
    attachThesisType($other);

    Embeddings::fake(function () {
        throw new RuntimeException('Skip semantic');
    });

    $response = $this->get('/projects?q=AI&type=master_thesis');

    $response->assertStatus(200);
    $response->assertSee('AI for soft robotics', false);
});

test('provider failure still returns keyword hits', function () {
    createSupervisor();

    $project = createProject([
        'name' => 'Soft robotics valve design',
        'short_description' => 'Hands-on lab work',
        'is_published' => true,
    ]);
    attachThesisType($project);

    Embeddings::fake(function () {
        throw new RuntimeException('OpenAI timeout');
    });

    $response = $this->get('/projects?q=robotics&type=master_thesis');

    $response->assertStatus(200);
    $response->assertSee('Soft robotics valve design', false);
    $response->assertSee('Semantic search is temporarily unavailable', false);
});

test('matching project past the old catalog cut is still returned by keywords', function () {
    createSupervisor();

    for ($i = 0; $i < 5; $i++) {
        $filler = createProject([
            'name' => "Filler materials project {$i}",
            'short_description' => 'Unrelated filler',
            'is_published' => true,
        ]);
        attachThesisType($filler);
    }

    $match = createProject([
        'name' => 'Late robotic manipulation catalogue entry',
        'short_description' => 'Should still be found',
        'is_published' => true,
    ]);
    attachThesisType($match);

    config(['ai.project_search.max_projects' => 3]);

    Embeddings::fake(function () {
        throw new RuntimeException('Skip semantic');
    });

    $response = $this->get('/projects?q='.rawurlencode('robotic manipulation').'&type=master_thesis');

    $response->assertStatus(200);
    $response->assertSee('Late robotic manipulation catalogue entry', false);
});

function assignInternalSupervisor(Project $project, User $supervisor): Project
{
    $project->supervisorLinks()->delete();
    ProjectSupervisor::create([
        'project_id' => $project->id,
        'supervisor_type' => User::class,
        'supervisor_id' => $supervisor->id,
        'order_rank' => 1,
    ]);

    return $project->fresh(['supervisorLinks.supervisor', 'tags']);
}

test('supervised by name returns only that supervisors projects despite by noise', function () {
    $bart = createSupervisor(['name' => 'Bart Verhaegh']);
    $other = createSupervisor(['name' => 'Johan Hoefnagels']);

    $bartProject = createProject([
        'name' => 'Nature inspired membranes',
        'short_description' => 'Experimental soft matter',
        'richtext_content' => '<p>Lab study without the word by.</p>',
        'project_owner_id' => $bart->id,
        'is_published' => true,
    ]);
    attachThesisType($bartProject);
    assignInternalSupervisor($bartProject, $bart);

    $noise = createProject([
        'name' => 'Steel fatigue by bending',
        'short_description' => 'Metal specimens prepared by lab technicians',
        'richtext_content' => '<p>Specimens are prepared by polishing and etching.</p>',
        'project_owner_id' => $other->id,
        'is_published' => true,
    ]);
    attachThesisType($noise);
    assignInternalSupervisor($noise, $other);
    storeCurrentEmbedding($noise, [0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8]);

    Embeddings::fake(function () {
        throw new RuntimeException('Semantic should be skipped for pure supervisor queries');
    });

    $response = $this->get('/projects?q='.rawurlencode('Supervised by Bart Verhaegh').'&type=master_thesis');

    $response->assertStatus(200);
    $response->assertSee('Nature inspired membranes', false);
    $response->assertDontSee('Steel fatigue by bending', false);
    $response->assertSee('Showing 1 project supervised by Bart Verhaegh', false);
});

test('topic leftover after supervisor name reorders but keeps all matched projects', function () {
    $bart = createSupervisor(['name' => 'Bart Verhaegh']);

    $fatigue = createProject([
        'name' => 'Fatigue of architected lattices',
        'short_description' => 'Cyclic loading experiments',
        'richtext_content' => '<p>Fatigue crack growth in lattices.</p>',
        'project_owner_id' => $bart->id,
        'is_published' => true,
    ]);
    attachThesisType($fatigue);
    assignInternalSupervisor($fatigue, $bart);

    $optics = createProject([
        'name' => 'Optical characterisation of gels',
        'short_description' => 'Imaging soft materials',
        'richtext_content' => '<p>No cyclic loading here.</p>',
        'project_owner_id' => $bart->id,
        'is_published' => true,
    ]);
    attachThesisType($optics);
    assignInternalSupervisor($optics, $bart);

    Embeddings::fake(function () {
        throw new RuntimeException('Skip semantic for keyword ordering assertion');
    });

    $response = $this->get('/projects?q='.rawurlencode('Bart Verhaegh fatigue').'&type=master_thesis');

    $response->assertStatus(200);
    $response->assertSee('Fatigue of architected lattices', false);
    $response->assertSee('Optical characterisation of gels', false);
    $response->assertSee('Showing 2 projects supervised by Bart Verhaegh', false);

    $html = $response->getContent();
    expect(strpos($html, 'Fatigue of architected lattices'))
        ->toBeLessThan(strpos($html, 'Optical characterisation of gels'));
});
