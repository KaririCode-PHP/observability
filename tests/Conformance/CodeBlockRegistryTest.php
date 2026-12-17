<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Conformance;

use KaririCode\Exception\ErrorCodeTable;
use KaririCode\Observability\Exception\ObCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ObCode against the ecosystem registry of record, CODE-BLOCKS.md of
 * kariricode/exception, read from the installed package (ADR-021).
 */
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    #[Test]
    public function obCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(ObCode::class);

        self::assertSame('OB', $table->prefix);
        self::assertSame([8200, 8249], [$table->block->first, $table->block->last]);
    }

    #[Test]
    public function theRegistryGivesThisPackageItsBlockAndPrefix(): void
    {
        $rows = array_values(array_filter(
            file(self::REGISTRY, FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $line): bool => str_contains($line, '| kariricode/observability |'),
        ));

        self::assertCount(1, $rows, 'one block for kariricode/observability');
        self::assertMatchesRegularExpression('/\A\| 8200–8249 \| OB \| kariricode\/observability \| (released|claimed) \|/u', $rows[0]);
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'trace context'   => [8200, 8202],
            'configuration'   => [8203, 8208],
            'context slots'   => [8209, 8209],
            'export'          => [8210, 8214],
            'redaction'       => [8215, 8215],
            'security events' => [8216, 8219],
            'metrics'         => [8220, 8229],
            'log handlers'    => [8230, 8239],
            'container'       => [8240, 8249],
        ];

        foreach (ObCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }
    }
}
