<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

class ProjectsApiCache
{
    public const KEY = 'api.projects.v2';

    public const TTL_MINUTES = 10;

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public static function remember(Closure $callback): array
    {
        return Cache::remember(self::KEY, now()->addMinutes(self::TTL_MINUTES), $callback);
    }

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }
}
