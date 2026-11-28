<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Decorator;

interface Mutator
{
    /** @param list<int> $items */
    public function mutate(array &$items): void;
}
