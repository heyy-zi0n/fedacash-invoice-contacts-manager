<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ContactCacheService
{
    public const TTL_SECONDS = 60;
    public const KEY_PREFIX = 'contacts:list:v1';
    public const GENERATION_KEY = 'contacts:list:v1:generation';
    public const LOCK_KEY = 'contacts:list:v1:lock';

    /**
     * Retrieve or cache a paginated/searched contact listing payload for 60 seconds.
     *
     * The active generation token is resolved BEFORE the database query callback runs,
     * and the result is stored under that exact generation token so concurrent mutations
     * rotating to a new generation can never be overwritten by an in-flight reader.
     *
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberList(string $search, int $page, int $perPage, Closure $callback): array
    {
        $generation = $this->getGenerationToken();
        $cacheKey = $this->buildQueryKey($generation, $search, $page, $perPage);

        /** @var array<string, mixed> $payload */
        $payload = Cache::remember($cacheKey, self::TTL_SECONDS, $callback);

        return $payload;
    }

    /**
     * Atomically invalidate all cached contact listing variants (default and parameterized)
     * by rotating the ULID generation token under an exclusive cache lock.
     */
    public function invalidate(): void
    {
        $this->executeWithLock(function (): void {
            Cache::forever(self::GENERATION_KEY, (string) Str::ulid());
        });
    }

    /**
     * Return the active generation token, initializing it under a lock if missing.
     */
    public function getGenerationToken(): string
    {
        $token = Cache::get(self::GENERATION_KEY);

        if (is_string($token) && $token !== '') {
            return $token;
        }

        return $this->executeWithLock(function (): string {
            $existing = Cache::get(self::GENERATION_KEY);

            if (is_string($existing) && $existing !== '') {
                return $existing;
            }

            $fresh = (string) Str::ulid();
            Cache::forever(self::GENERATION_KEY, $fresh);

            return $fresh;
        });
    }

    /**
     * Resolve the cache key for the currently active generation and query parameter tuple.
     */
    public function resolveQueryKey(string $search, int $page, int $perPage): string
    {
        return $this->buildQueryKey($this->getGenerationToken(), $search, $page, $perPage);
    }

    /**
     * Build the deterministic generation-scoped cache key for any listing query,
     * including the default page.
     */
    public function buildQueryKey(string $generation, string $search, int $page, int $perPage): string
    {
        $normalizedSearch = mb_strtolower(trim($search));

        $queryHash = hash('sha256', json_encode([
            'search' => $normalizedSearch,
            'page' => $page,
            'per_page' => $perPage,
        ], JSON_THROW_ON_ERROR));

        return self::KEY_PREFIX.':'.$generation.':query:'.$queryHash;
    }

    /**
     * Execute a cache state transition under an atomic cache lock.
     *
     * @template T
     * @param  Closure(): T  $operation
     * @return T
     */
    private function executeWithLock(Closure $operation): mixed
    {
        return Cache::lock(self::LOCK_KEY, 5)->block(3, $operation);
    }
}
