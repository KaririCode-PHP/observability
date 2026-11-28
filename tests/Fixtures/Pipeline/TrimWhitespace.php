<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Pipeline;

use KaririCode\Contract\Processor\Processor;

/** Named processor, so decorators derive `processor.trim_whitespace` from its short name. */
final class TrimWhitespace implements Processor
{
    #[\Override]
    public function process(mixed $input): mixed
    {
        return is_string($input) ? trim($input) : $input;
    }
}
