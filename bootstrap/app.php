<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->validateCsrfTokens(except: [
            'saml/acs',
            'saml/sls',
        ]);
        // Redirect old production domain to APP_URL (path + query preserved)
        $middleware->prepend(\App\Http\Middleware\RedirectOldDomain::class);
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('avatars:resize')->dailyAt('01:00');
        $schedule->command('projects:randomize-rankings')->dailyAt('02:00');
        $schedule->command('projects:generate-search-summaries')->dailyAt('03:00');
        $schedule->command('projects:index --limit=25')
            ->everyTenMinutes()
            ->withoutOverlapping();
    })
    ->withExceptions(function (Exceptions $exceptions) {
        \Spatie\LaravelFlare\Facades\Flare::handles($exceptions);
    })->create();
