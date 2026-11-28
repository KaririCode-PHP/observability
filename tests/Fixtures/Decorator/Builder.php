<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Decorator;

interface Builder
{
    public function with(string $key): static;
}
