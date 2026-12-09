<?php

use App\Http\Controllers\Api\ProjectController;
use App\Http\Middleware\AuthenticateApiClient;
use Illuminate\Support\Facades\Route;

// Read-only list of open projects for a machine-to-machine client.
// Bearer token, 60 requests per minute, response cached for up to 10 minutes.
Route::get('/projects', [ProjectController::class, 'index'])
    ->middleware(['throttle:projects-api', AuthenticateApiClient::class]);
