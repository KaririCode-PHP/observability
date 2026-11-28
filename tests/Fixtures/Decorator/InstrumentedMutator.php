<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Decorator;

use KaririCode\Observability\Attribute\Traced;

final class InstrumentedMutator implements Mutator
{
    #[Traced]
    public function mutate(array &$items): void
    {
        $items[] = 1;
    }
}
