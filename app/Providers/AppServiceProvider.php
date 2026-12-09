<?php

namespace App\Providers;

use App\Auth\Guards\StudentsGuard;
use App\Auth\Providers\StudentsProvider;
use App\Listeners\ActivateUserOnWebLogin;
use App\Listeners\ConnectPendingSurfId;
use App\Models\ApiClient;
use App\Models\Division;
use App\Models\Project;
use App\Models\ProjectSupervisor;
use App\Support\ProjectsApiCache;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Opcodes\LogViewer\Facades\LogViewer;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register custom students guard
        Auth::extend('students', function (Application $app, string $name, array $config) {
            $session = $app['session.store'];
            $provider = new StudentsProvider($session);

            return new StudentsGuard($provider, $session);
        });

        // Register custom students provider
        Auth::provider('students', function (Application $app, array $config) {
            $session = $app['session.store'];

            return new StudentsProvider($session);
        });

        // Link a pending SURF identity (stored after a failed admin SSO) once the
        // user authenticates with email + password, so SSO works next time.
        Event::listen(Login::class, ConnectPendingSurfId::class);
        Event::listen(Login::class, ActivateUserOnWebLogin::class);

        LogViewer::auth(function ($request) {
            return Auth::check() && Auth::user()->hasRole('Administrator');
        });

        View::share('divisions', Schema::hasTable('divisions') ? Division::orderBy('name')->get() : collect());

        Auth::viaRequest('api-client', function (Request $request): ?ApiClient {
            return ApiClient::findByPlainToken((string) $request->bearerToken());
        });

        RateLimiter::for('projects-api', function (Request $request) {
            $bearer = (string) $request->bearerToken();
            $key = $bearer !== '' ? 'token:'.hash('sha256', $bearer) : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        Project::saved(fn () => ProjectsApiCache::forget());
        Project::deleted(fn () => ProjectsApiCache::forget());
        ProjectSupervisor::saved(fn () => ProjectsApiCache::forget());
        ProjectSupervisor::deleted(fn () => ProjectsApiCache::forget());
    }
}
