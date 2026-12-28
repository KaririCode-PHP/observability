<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\HealthCheck;

use KaririCode\Observability\Core\HealthCheck\Check\CacheCheck;
use KaririCode\Observability\Core\HealthCheck\Check\DatabaseCheck;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A check answers unhealthy, with the reason, whatever its service does. */
final class BuiltInChecksTest extends TestCase
{
    #[Test]
    public function aDriverWithoutATimeoutAttributeIsAskedAnyway(): void
    {
        $connection = new class ('sqlite::memory:') extends \PDO {
            #[\Override]
            public function setAttribute(int $attribute, mixed $value): bool
            {
                throw new \PDOException('Driver does not support this function');
            }
        };

        self::assertTrue(new DatabaseCheck($connection)->check()->isHealthy());
    }

    #[Test]
    public function aQueryWithoutAResultIsUnhealthy(): void
    {
        $connection = new class ('sqlite::memory:') extends \PDO {
            #[\Override]
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                return false;
            }
        };

        $result = new DatabaseCheck($connection)->check();

        self::assertFalse($result->isHealthy());
        self::assertSame('SELECT 1 returned false', $result->message);
    }

    #[Test]
    public function aLostConnectionIsUnhealthyAndNamesTheReason(): void
    {
        $connection = new class ('sqlite::memory:') extends \PDO {
            #[\Override]
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                throw new \PDOException('server has gone away');
            }
        };

        $result = new DatabaseCheck($connection)->check();

        self::assertFalse($result->isHealthy());
        self::assertSame('Database unreachable: server has gone away', $result->message);
    }

    #[Test]
    public function aCacheThatThrowsIsUnhealthyAndNamesTheReason(): void
    {
        $check = new CacheCheck(
            static fn(string $key, string $value, int $ttl): bool => throw new \RuntimeException('connection refused'),
            static fn(string $key): mixed => null,
            static fn(string $key): bool => true,
        );

        $result = $check->check();

        self::assertFalse($result->isHealthy());
        self::assertSame('Cache unreachable: connection refused', $result->message);
    }
}
