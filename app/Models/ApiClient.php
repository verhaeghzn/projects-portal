<?php

namespace App\Models;

use Database\Factories\ApiClientFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiClient extends Model implements AuthenticatableContract
{
    /** @use HasFactory<ApiClientFactory> */
    use Authenticatable, HasFactory;

    protected $fillable = [
        'name',
        'notes',
        'token_hash',
        'token_prefix',
        'last_used_at',
        'revoked_at',
        'created_by_id',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /**
     * @return array{plain: string, token_hash: string, token_prefix: string}
     */
    public static function issueToken(): array
    {
        $plain = 'pp_'.bin2hex(random_bytes(32));

        return [
            'plain' => $plain,
            'token_hash' => hash('sha256', $plain),
            'token_prefix' => substr($plain, 0, 11),
        ];
    }

    public static function findByPlainToken(string $plain): ?self
    {
        if ($plain === '') {
            return null;
        }

        $client = static::query()
            ->where('token_hash', hash('sha256', $plain))
            ->first();

        if (! $client || $client->isRevoked()) {
            return null;
        }

        return $client;
    }

    public function rotateToken(): string
    {
        $issued = static::issueToken();

        $this->forceFill([
            'token_hash' => $issued['token_hash'],
            'token_prefix' => $issued['token_prefix'],
            'revoked_at' => null,
        ])->save();

        return $issued['plain'];
    }

    public function markUsed(): void
    {
        if ($this->last_used_at !== null && $this->last_used_at->gt(now()->subMinute())) {
            return;
        }

        static::query()->whereKey($this->getKey())->update([
            'last_used_at' => now(),
        ]);

        $this->last_used_at = now();
    }
}
