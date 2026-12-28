<?php

declare(strict_types=1);

namespace KaririCode\Observability\Core\HealthCheck\Check;

use KaririCode\Observability\Contract\HealthCheck;
use KaririCode\Observability\Core\HealthCheck\HealthResult;

/**
 * Verifies a cache backend with a write → read → delete cycle.
 *
 * Protocol-agnostic: pass the three operations of any PSR-16 cache (or
 * any client) as callables. The probe key is random, written with a
 * 10-second TTL and deleted after the read, so a failed check leaves at
 * most a short-lived key behind.
 *
 * Preconditions: the setter returns true on success and takes (key, value,
 * ttl in seconds); the getter returns what was stored. A failure message
 * carries the client's exception message, so the report is for operators
 * only.
 *
 * Thread-safety: stateless; concurrent probes use different keys.
 *
 * Side effects: writes, reads and deletes one cache key.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Core\HealthCheck\Check\CacheCheck;
 *
 * $items = [];
 * $check = new CacheCheck(
 *     function (string $key, string $value, int $ttl) use (&$items): bool {
 *         $items[$key] = $value;
 *         return true;
 *     },
 *     function (string $key) use (&$items): ?string { return $items[$key] ?? null; },
 *     function (string $key) use (&$items): void { unset($items[$key]); },
 * );
 *
 * assert($check->check()->isHealthy() && $items === []);
 * ```
 *
 * References: PSR-16; SPEC-001 §12.
 *
 * @api
 */
final class CacheCheck implements HealthCheck
{
    private const string PROBE_VALUE = 'ok';

    /** @var \Closure(string, string, int): mixed */
    private readonly \Closure $setter;

    /** @var \Closure(string): mixed */
    private readonly \Closure $getter;

    /** @var \Closure(string): mixed */
    private readonly \Closure $deleter;

    /**
     * @param callable(string, string, int): mixed $setter  fn(key, value, ttl) — must return true
     * @param callable(string): mixed              $getter  fn(key) — the stored value
     * @param callable(string): mixed              $deleter fn(key)
     */
    public function __construct(callable $setter, callable $getter, callable $deleter)
    {
        $this->setter = $setter(...);
        $this->getter = $getter(...);
        $this->deleter = $deleter(...);
    }

    #[\Override]
    public function check(): HealthResult
    {
        $key = '__health_check_' . bin2hex(random_bytes(4));

        try {
            if (($this->setter)($key, self::PROBE_VALUE, 10) !== true) {
                return HealthResult::unhealthy('Cache SET failed');
            }

            $read = ($this->getter)($key);
            ($this->deleter)($key);

            return $read === self::PROBE_VALUE
                ? HealthResult::healthy()
                : HealthResult::unhealthy('Cache GET returned ' . get_debug_type($read) . ' instead of the written value');
        } catch (\Throwable $exception) {
            return HealthResult::unhealthy("Cache unreachable: {$exception->getMessage()}");
        }
    }
}
