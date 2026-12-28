<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixture\Queue;

/** Stands for a class whose code runs when it is unserialized: it counts each time. */
final class WakingObject
{
    public static int $woken = 0;

    public function __wakeup(): void
    {
        self::$woken++;
    }
}
