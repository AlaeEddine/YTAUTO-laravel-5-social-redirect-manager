<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Compte social connecte via le centre OAuth L5. Tokens chiffres (Crypt).
 */
class SocialAccount extends Model
{
    protected $table = 'l5_social_accounts';

    protected $guarded = [];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'token_expires_at' => 'datetime',
            'refresh_expires_at' => 'datetime',
            'scopes_granted' => 'array',
            'capabilities' => 'array',
            'last_checked_at' => 'datetime',
            'last_publish_at' => 'datetime',
        ];
    }

    public function posts(): HasMany
    {
        return $this->hasMany(SocialPost::class);
    }

    // --- Gestion chiffree des tokens ------------------------------------

    public function setAccessToken(?string $plain): void
    {
        $this->access_token = $plain === null ? null : encrypt($plain);
    }

    public function getAccessToken(): ?string
    {
        if (empty($this->access_token)) {
            return null;
        }

        try {
            return decrypt($this->access_token);
        } catch (\Throwable $e) {
            return null; // token illisible : a re-connecter, jamais d'erreur silencieuse en publication
        }
    }

    public function setRefreshToken(?string $plain): void
    {
        $this->refresh_token = $plain === null ? null : encrypt($plain);
    }

    public function getRefreshToken(): ?string
    {
        if (empty($this->refresh_token)) {
            return null;
        }

        try {
            return decrypt($this->refresh_token);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function tokenIsExpired(): bool
    {
        return $this->token_expires_at !== null
            && $this->token_expires_at->isPast();
    }

    public function canPublish(array $requiredCapabilities = []): bool
    {
        if ($this->status !== 'connected') {
            return false;
        }
        $caps = $this->capabilities ?? [];
        foreach ($requiredCapabilities as $cap) {
            if (($caps[$cap] ?? false) !== true) {
                return false;
            }
        }
        return true;
    }
}
