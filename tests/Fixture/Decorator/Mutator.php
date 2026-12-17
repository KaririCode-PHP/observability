<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixture\Decorator;

interface Mutator
{
    /** @param list<int> $items */
    public function mutate(array &$items): void;
}
