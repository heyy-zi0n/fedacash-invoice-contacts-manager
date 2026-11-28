<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class InvoiceCacheService
{
    public const TTL_SECONDS = 60;
    public const KEY_PREFIX = 'invoices:list:v1';
    public const GENERATION_KEY = 'invoices:list:v1:generation';
    public const LOCK_KEY = 'invoices:list:v1:lock';

    /**
     * Retrieve or cache a paginated/filtered invoice listing payload for 60 seconds.
     *
     * The active generation token is resolved BEFORE the database query callback runs,
     * and the result is stored under that exact generation token.
     *
     * @param  array<string, mixed>  $filters
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberList(array $filters, int $page, int $perPage, Closure $callback): array
    {
        $generation = $this->getGenerationToken();
        $cacheKey = $this->buildQueryKey($generation, $filters, $page, $perPage);

        /** @var array<string, mixed> $payload */
        $payload = Cache::remember($cacheKey, self::TTL_SECONDS, $callback);

        return $payload;
    }

    /**
     * Atomically invalidate all cached invoice listing variants by rotating the ULID
     * generation token under an exclusive cache lock.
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
     * Resolve the cache key for the currently active generation and filter tuple.
     *
     * @param  array<string, mixed>  $filters
     */
    public function resolveQueryKey(array $filters, int $page, int $perPage): string
    {
        return $this->buildQueryKey($this->getGenerationToken(), $filters, $page, $perPage);
    }

    /**
     * Build the deterministic generation-scoped cache key for any invoice listing query.
     *
     * @param  array<string, mixed>  $filters
     */
    public function buildQueryKey(string $generation, array $filters, int $page, int $perPage): string
    {
        $normalized = [
            'status' => isset($filters['status']) ? mb_strtolower(trim((string) $filters['status'])) : '',
            'contact_id' => isset($filters['contact_id']) && $filters['contact_id'] !== null ? (int) $filters['contact_id'] : null,
            'search' => isset($filters['search']) ? mb_strtolower(trim((string) $filters['search'])) : '',
            'page' => $page,
            'per_page' => $perPage,
        ];

        $queryHash = hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR));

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
