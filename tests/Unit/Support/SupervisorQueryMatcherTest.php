<?php

use App\Models\ProjectSupervisor;
use App\Models\User;
use App\Support\SupervisorQueryMatcher;

beforeEach(function () {
    seedTestData();
});

function projectWithSupervisor(User $supervisor, array $attributes = [])
{
    $project = createProject(array_merge([
        'project_owner_id' => $supervisor->id,
        'is_published' => true,
    ], $attributes));

    $project->supervisorLinks()->delete();
    ProjectSupervisor::create([
        'project_id' => $project->id,
        'supervisor_type' => User::class,
        'supervisor_id' => $supervisor->id,
        'order_rank' => 1,
    ]);

    return $project->fresh(['supervisorLinks.supervisor']);
}

function projectWithExternalSupervisor(string $externalName, array $attributes = [])
{
    $owner = createSupervisor();
    $project = createProject(array_merge([
        'project_owner_id' => $owner->id,
        'is_published' => true,
    ], $attributes));

    $project->supervisorLinks()->delete();
    ProjectSupervisor::create([
        'project_id' => $project->id,
        'supervisor_type' => User::class,
        'supervisor_id' => $owner->id,
        'order_rank' => 1,
    ]);
    ProjectSupervisor::create([
        'project_id' => $project->id,
        'supervisor_type' => null,
        'supervisor_id' => null,
        'external_supervisor_name' => $externalName,
        'order_rank' => 2,
    ]);

    return $project->fresh(['supervisorLinks.supervisor']);
}

test('full name strongly matches and leaves topic leftover', function () {
    $bart = createSupervisor(['name' => 'Bart Verhaegh']);
    $other = createSupervisor(['name' => 'Johan Hoefnagels']);

    $bartProject = projectWithSupervisor($bart, ['name' => 'Bart fatigue study']);
    $otherProject = projectWithSupervisor($other, ['name' => 'Other steel study']);

    $result = app(SupervisorQueryMatcher::class)->match(
        'Supervised by Bart Verhaegh fatigue',
        collect([$bartProject, $otherProject]),
    );

    expect($result['matched'])->toBeTrue()
        ->and($result['supervisor_names'])->toContain('Bart Verhaegh')
        ->and($result['project_ids'])->toBe([(int) $bartProject->id])
        ->and($result['leftover_query'])->toBe('fatigue');
});

test('surname alone matches when the query has no topic words', function () {
    $bart = createSupervisor(['name' => 'Bart Verhaegh']);
    $project = projectWithSupervisor($bart);

    $result = app(SupervisorQueryMatcher::class)->match(
        'Verhaegh',
        collect([$project]),
    );

    expect($result['matched'])->toBeTrue()
        ->and($result['project_ids'])->toBe([(int) $project->id])
        ->and($result['leftover_query'])->toBe('');
});

test('shared first name with a cue matches every supervisor with that name part', function () {
    $bartA = createSupervisor(['name' => 'Bart Verhaegh']);
    $bartB = createSupervisor(['name' => 'Bart Other']);
    $other = createSupervisor(['name' => 'Johan Hoefnagels']);

    $projectA = projectWithSupervisor($bartA, ['name' => 'Project A']);
    $projectB = projectWithSupervisor($bartB, ['name' => 'Project B']);
    $projectC = projectWithSupervisor($other, ['name' => 'Project C']);

    $result = app(SupervisorQueryMatcher::class)->match(
        'projects by Bart',
        collect([$projectA, $projectB, $projectC]),
    );

    expect($result['matched'])->toBeTrue()
        ->and($result['project_ids'])->toContain((int) $projectA->id)
        ->and($result['project_ids'])->toContain((int) $projectB->id)
        ->and($result['project_ids'])->not->toContain((int) $projectC->id);
});

test('accented names fold to ascii for matching', function () {
    $supervisor = createSupervisor(['name' => 'Markus Hütter']);
    $project = projectWithSupervisor($supervisor);

    $result = app(SupervisorQueryMatcher::class)->match(
        'Hutter',
        collect([$project]),
    );

    expect($result['matched'])->toBeTrue()
        ->and($result['project_ids'])->toBe([(int) $project->id]);
});

test('particles are ignored when matching names', function () {
    $supervisor = createSupervisor(['name' => 'Hans van Dommelen']);
    $project = projectWithSupervisor($supervisor);

    $result = app(SupervisorQueryMatcher::class)->match(
        'Supervised by Hans Dommelen',
        collect([$project]),
    );

    expect($result['matched'])->toBeTrue()
        ->and($result['project_ids'])->toBe([(int) $project->id])
        ->and($result['leftover_query'])->toBe('');
});

test('external supervisor names strip parenthetical emails', function () {
    $project = projectWithExternalSupervisor('Bob Huisman (r.j.huisman@tue.nl)');

    $result = app(SupervisorQueryMatcher::class)->match(
        'Supervised by Bob Huisman',
        collect([$project]),
    );

    expect($result['matched'])->toBeTrue()
        ->and($result['project_ids'])->toBe([(int) $project->id]);
});

test('surname inside a topic query without a cue does not restrict results', function () {
    $supervisor = createSupervisor(['name' => 'Johan Hoefnagels']);
    $project = projectWithSupervisor($supervisor);

    $result = app(SupervisorQueryMatcher::class)->match(
        'Hoefnagels EBSD',
        collect([$project]),
    );

    expect($result['matched'])->toBeFalse()
        ->and($result['project_ids'])->toBe([])
        ->and($result['leftover_query'])->toBe('Hoefnagels EBSD');
});

test('prof cue allows a weak surname match', function () {
    $supervisor = createSupervisor(['name' => 'Johan Hoefnagels']);
    $project = projectWithSupervisor($supervisor);

    $result = app(SupervisorQueryMatcher::class)->match(
        'prof Hoefnagels',
        collect([$project]),
    );

    expect($result['matched'])->toBeTrue()
        ->and($result['project_ids'])->toBe([(int) $project->id]);
});
