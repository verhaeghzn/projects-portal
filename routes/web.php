<?php

use App\Helpers\SamlHelper;
use App\Http\Controllers\ApiDocsController;
use App\Http\Controllers\Auth\SamlController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OnboardingWelcomeController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectExportController;
use App\Http\Controllers\PublicPastProjectsRssFeedController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// SAML routes (ACS and SLS are excluded from CSRF in bootstrap/app.php)
Route::get('/saml/login', [SamlController::class, 'login'])->name('saml.login');
Route::get('/saml/link', [SamlController::class, 'link'])->middleware(['web', 'auth'])->name('saml.link');
Route::post('/saml/acs', [SamlController::class, 'acs'])->name('saml.acs');
Route::get('/saml/logout', [SamlController::class, 'logout'])->name('saml.logout');
Route::get('/saml/sls', [SamlController::class, 'sls'])->name('saml.sls');
Route::get('/saml/metadata', [SamlController::class, 'metadata'])->name('saml.metadata');

// Always-public routes. The homepage and the "Past Projects" list are reachable
// without authentication. The past list shows only publicly published projects to
// guests (see ProjectController::past).
Route::get('/', function () {
    return view('welcome');
})->name('home');

// Public reference for the machine-to-machine projects API. Not behind SAML.
Route::get('/api-docs', ApiDocsController::class)->name('api.docs');

Route::get('/projects/past', [ProjectController::class, 'past'])->name('projects.past');
Route::get('/projects/past/feed.rss', PublicPastProjectsRssFeedController::class)->name('projects.past.feed');

// Auth-gated routes - require SAML auth only if SAML login is required.
$middleware = SamlHelper::isLoginRequired() ? [\App\Http\Middleware\RedirectToSamlLogin::class] : [];
Route::middleware($middleware)->group(function () {
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');

    // Division project listings. Canonical URLs use the division abbreviation (e.g. /projects/cem).
    // Old slug-based URLs (e.g. /projects/computational-experimental-mechanics) are redirected for backwards compatibility.
    $divisionAbbrevs = [
        'thermo-fluids-engineering' => 'tfe',
        'computational-experimental-mechanics' => 'cem',
        'dynamical-systems-design' => 'dsd',
    ];

    foreach ($divisionAbbrevs as $divisionSlug => $abbrev) {
        Route::get('/projects/'.$abbrev, [ProjectController::class, 'index'])
            ->defaults('division', $divisionSlug)
            ->name('projects.division.'.$divisionSlug);

        Route::get('/projects/'.$divisionSlug, function (Request $request) use ($divisionSlug) {
            return redirect()->route('projects.division.'.$divisionSlug, $request->query(), 301);
        });
    }

    Route::get('/contact', [ContactController::class, 'index'])->name('contact');
    Route::get('/privacy', [PrivacyController::class, 'index'])->name('privacy');
});

// Project detail page. Registered after the literal /projects/* routes so they take
// precedence. Publicly published projects are reachable without auth; other projects
// are gated for guests inside ProjectController::show.
Route::get('/projects/{project:slug}', [ProjectController::class, 'show'])->name('projects.show');

// Backend project export (CSV) used by a division to divide its own projects.
Route::get('/admin/divisions/{division}/projects/export', ProjectExportController::class)
    ->middleware(['web', 'auth'])
    ->name('admin.divisions.projects.export');

Route::get('/onboarding/welcome', [OnboardingWelcomeController::class, 'show'])->name('onboarding.welcome');
Route::get('/onboarding/{token}', [OnboardingController::class, 'show'])->name('onboarding.show');
Route::post('/onboarding/{token}', [OnboardingController::class, 'store'])->name('onboarding.store');
