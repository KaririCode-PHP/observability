<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixture\Decorator;

interface Builder
{
    public function with(string $key): static;
}
