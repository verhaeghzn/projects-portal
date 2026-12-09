<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates a machine-to-machine client from Authorization: Bearer <token>.
 */
class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('api');
        $guard->forgetUser();

        $client = $guard->user();

        if (! $client instanceof ApiClient) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        Auth::shouldUse('api');
        $client->markUsed();

        return $next($request);
    }
}
