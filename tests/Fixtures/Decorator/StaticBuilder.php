<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Decorator;

use KaririCode\Observability\Attribute\Traced;

final class StaticBuilder implements Builder
{
    #[Traced]
    public function with(string $key): static
    {
        return $this;
    }
}
