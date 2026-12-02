<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectSearchLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'query',
        'thesis_type',
        'division_slug',
        'result_count',
        'duration_ms',
        'used_semantic',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'result_count' => 'integer',
            'duration_ms' => 'integer',
            'used_semantic' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}
