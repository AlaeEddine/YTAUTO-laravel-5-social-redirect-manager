<?php

namespace App\Services\State;

use App\Models\StateEntry;
use Illuminate\Support\Facades\Cache;

/**
 * Etat interne L5 : curseurs de polling, verrous de reprise, compteurs.
 * Persiste en table l5_state (base joboffers) + cache fichier local.
 */
class L5State
{
    public function get(string $key, ?string $default = null): ?string
    {
        $row = StateEntry::where('key', $key)->first();
        return $row->value ?? $default;
    }

    public function set(string $key, ?string $value): void
    {
        StateEntry::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'updated_at' => now()],
        );
    }

    public function getInteger(string $key, int $default = 0): int
    {
        $raw = $this->get($key);
        return $raw === null ? $default : (int) $raw;
    }

    public function incrementCounter(string $key, string $scopeDate): int
    {
        $cacheKey = "l5_counter_{$key}_{$scopeDate}";
        $value = (int) Cache::get($cacheKey, 0) + 1;
        $ttl = now()->endOfDay()->diffInSeconds(now()) + 60;
        Cache::put($cacheKey, $value, $ttl);
        $this->set($key.'.'.$scopeDate, (string) $value);
        return $value;
    }

    /** Verrou simple pour eviter deux decouvertes concurrentes. */
    public function acquireLock(string $name, int $ttlSeconds = 300): bool
    {
        return (bool) Cache::lock('l5_lock_'.$name, $ttlSeconds)->get();
    }

    public function releaseLock(string $name): void
    {
        Cache::lock('l5_lock_'.$name)->release();
    }
}
