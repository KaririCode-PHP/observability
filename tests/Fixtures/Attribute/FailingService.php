<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Fixtures\Attribute;

use KaririCode\Observability\Attribute\Metered;
use KaririCode\Observability\Attribute\Traced;

final class FailingService
{
    #[Traced(spanName: 'failing.call')]
    #[Metered(metricName: 'failing')]
    public function fail(): never
    {
        throw new \RuntimeException('Boom');
    }
}
