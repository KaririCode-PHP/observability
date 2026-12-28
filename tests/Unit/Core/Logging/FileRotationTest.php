<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Unit\Core\Logging;

use KaririCode\Observability\Core\Logging\Handler\FileHandler;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// rotate() deletes files, so it may only take names that the handler
// writes for that very channel.

#[CoversClass(FileHandler::class)]
final class FileRotationTest extends TestCase
{
    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/rotation-' . bin2hex(random_bytes(8));
        mkdir($this->directory . '/tenant', recursive: true);
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach ([$this->directory . '/tenant', $this->directory] as $directory) {
            array_map(unlink(...), array_filter(glob($directory . '/*') ?: [], is_file(...)));
            rmdir($directory);
        }
    }

    #[Test]
    public function rotatingAChannelKeepsTheFilesOfAChannelWhoseNameContinuesIt(): void
    {
        $handler = new FileHandler($this->directory, maxDays: 14);
        $this->old('app-2026-01-01.log', 'app-http-2026-01-01.log', 'app-2026-01-01-2026-01-02.log', 'app-notes.log', 'app-2026-01-01.log.bak', 'my-app-2026-01-01.log');

        $handler->rotate('app');

        self::assertSame(['app-2026-01-01-2026-01-02.log', 'app-2026-01-01.log.bak', 'app-http-2026-01-01.log', 'app-notes.log', 'my-app-2026-01-01.log'], $this->files());

        $handler->rotate('app-http');

        self::assertSame(['app-2026-01-01-2026-01-02.log', 'app-2026-01-01.log.bak', 'app-notes.log', 'my-app-2026-01-01.log'], $this->files());
    }

    #[Test]
    public function aFileWithinTheRetentionStays(): void
    {
        $handler = new FileHandler($this->directory, maxDays: 14);
        $handler->handle(new LogEntry(LogLevel::Info, 'today'));
        touch($this->directory . '/app-2026-01-02.log', time() - 13 * 86_400);
        $this->old('app-2026-01-01.log');

        $handler->rotate();

        self::assertSame(['app-2026-01-02.log', 'app-' . date('Y-m-d') . '.log'], $this->files());
        self::assertStringEndsWith("\"message\":\"today\",\"channel\":\"app\"}\n", (string) file_get_contents($this->directory . '/app-' . date('Y-m-d') . '.log'));
    }

    #[Test]
    public function aChannelNameIsTakenAsWrittenAndMayNameASubdirectory(): void
    {
        $handler = new FileHandler($this->directory, maxDays: 14);
        $this->old('a[bc]-2026-01-01.log', 'ab-2026-01-01.log', 'tenant/app-2026-01-01.log', 'tenant/app-http-2026-01-01.log');

        $handler->rotate('a[bc]');
        $handler->rotate('*');
        $handler->rotate('tenant/app');

        self::assertSame(['ab-2026-01-01.log'], $this->files());
        self::assertSame(['app-http-2026-01-01.log'], $this->files('/tenant'));
    }

    #[Test]
    public function rotatingBeforeTheFirstWriteDoesNothing(): void
    {
        new FileHandler($this->directory . '/not-yet')->rotate();

        self::assertDirectoryDoesNotExist($this->directory . '/not-yet');
    }

    private function old(string ...$names): void
    {
        foreach ($names as $name) {
            touch($this->directory . '/' . $name, time() - 40 * 86_400);
        }
    }

    /** @return list<string> */
    private function files(string $subdirectory = ''): array
    {
        $files = array_filter(glob($this->directory . $subdirectory . '/*') ?: [], is_file(...));

        return array_values(array_map(basename(...), $files));
    }
}
