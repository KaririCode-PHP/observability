<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixture\Decorator;

use KaririCode\Observability\Attribute\Traced;

final class StaticBuilder implements Builder
{
    #[Traced]
    public function with(string $key): static
    {
        return $this;
    }
}
