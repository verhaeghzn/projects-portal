<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectEmbedding extends Model
{
    protected $fillable = [
        'project_id',
        'source_hash',
        'model',
        'dimensions',
        'embedding',
        'embedded_at',
        'attempts',
        'last_error',
        'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'embedding' => 'array',
            'dimensions' => 'integer',
            'attempts' => 'integer',
            'embedded_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function isCurrent(string $sourceHash, string $model, int $dimensions): bool
    {
        return $this->source_hash === $sourceHash
            && $this->model === $model
            && (int) $this->dimensions === $dimensions
            && is_array($this->embedding)
            && $this->embedding !== [];
    }
}
