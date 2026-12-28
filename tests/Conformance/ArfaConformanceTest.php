<?php

declare(strict_types=1);

namespace KaririCode\Observability\Tests\Conformance;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Observability\Contract\Propagator;
use KaririCode\Observability\Contract\Sampler;
use KaririCode\Observability\Exception\ObCode;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ARFA 1.3 Level 1 and Spec V4.3.3 rules checked on the source tree, so a
 * violation fails CI instead of depending on review. Errata IDs follow the
 * canonical numbering (E-008 type taxonomy, E-009 levels, E-044 G4 keys,
 * E-047 messages); section numbers refer to Spec V4.3.3.
 */
final class ArfaConformanceTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /** The code table is backed: kariricode/exception's ErrorCode extends \BackedEnum (ADR-021). */
    private const array BACKED_ENUMS = ['src/Exception/ObCode.php'];

    private const array FAMILIES = [Validation::class, NotFound::class, Configuration::class, Protocol::class, ContainerFailure::class, Runtime::class];

    private const array RETIRED_CODES = [8202, 8211, 8212, 8213, 8222, 8240];

    /** The markers of comment criteria C2–C5 (Spec V4.3.3 §17); C1 is the summary that opens the docblock. */
    private const array COMMENT_MARKERS = ['Preconditions:', 'Thread-safety:', 'Side effects:', 'Example', 'References:'];

    private const string CLASS_DECLARATION = '/^\s*((?:(?:final|abstract|readonly)\s+)*)(class|interface|trait|enum)\s+(\w+)/m';

    // ── Spec V4.0 errata ─────────────────────────────────────────────────

    #[Test]
    public function noJsonSerialize(): void
    {
        self::assertSame([], $this->filesMatching('src', '/function\s+jsonSerialize\s*\(/'), 'E-001');
    }

    #[Test]
    public function noPropertyHooksOnReadonlyClasses(): void
    {
        $violations = [];
        foreach ($this->files('src') as $file) {
            $content = $this->read($file);
            if (str_contains($content, 'readonly class') && preg_match('/\{\s*(?:get|set)\s*(?:=>|\{)/', $content) === 1) {
                $violations[] = $this->relative($file);
            }
        }

        self::assertSame([], $violations, 'E-002');
    }

    #[Test]
    public function enumsArePure(): void
    {
        self::assertSame(self::BACKED_ENUMS, $this->filesMatching('src', '/^\s*enum\s+\w+\s*:\s*\w+/m'), 'E-003');
    }

    #[Test]
    public function noToArrayOrFromArray(): void
    {
        self::assertSame([], $this->filesMatching('src', '/function\s+(?:toArray|fromArray)\s*\(/'), 'E-004');
    }

    #[Test]
    public function docblocksHaveNoTautologicalOpeners(): void
    {
        self::assertSame(
            [],
            $this->filesMatching('src', '/\*\s+(?:Gets the|Sets the|Returns the|Represents an?|Executes the)\b/'),
            'E-005',
        );
    }

    #[Test]
    public function concreteClassesAreFinal(): void
    {
        $violations = [];
        foreach ($this->files('src') as $file) {
            preg_match_all(self::CLASS_DECLARATION, $this->read($file), $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                if ($match[2] === 'class' && !str_contains($match[1], 'final')) {
                    $violations[] = $this->relative($file);
                }
            }
        }

        self::assertSame([], $violations, 'E-006');
    }

    #[Test]
    public function dataCarriersAreFinalReadonly(): void
    {
        $violations = [];
        foreach (['src/ValueObject', 'src/Event', 'src/Configuration'] as $directory) {
            foreach ($this->files($directory) as $file) {
                if (!str_contains($this->read($file), 'final readonly class')) {
                    $violations[] = $this->relative($file);
                }
            }
        }

        self::assertSame([], $violations, 'E-008');
    }

    #[Test]
    public function composerDeclaresConformanceLevelOne(): void
    {
        $declared = self::path($this->composer(), 'extra', 'kariricode');

        self::assertSame(1, self::path($declared, 'arfa', 'level'), 'E-009, §29 G4');
        self::assertContains(self::path($declared, 'asvs', 'level'), [1, 2, 3], '§29 G4');
        self::assertSame('4.11.0', self::path($declared, 'spec'), 'E-044');
    }

    // ── Code Quality Directive V4.0 ──────────────────────────────────────

    #[Test]
    public function sectionMarkersAreSeventyTwoCharacters(): void
    {
        $violations = [];
        foreach (array_merge($this->files('src'), $this->files('tests')) as $file) {
            foreach (explode("\n", $this->read($file)) as $number => $line) {
                if (str_starts_with(trim($line), '// ──') && mb_strlen(trim($line)) !== 72) {
                    $violations[] = $this->relative($file) . ':' . ($number + 1);
                }
            }
        }

        self::assertSame([], $violations);
    }

    #[Test]
    public function oneClassLikePerFile(): void
    {
        $violations = [];
        foreach (array_merge($this->files('src'), $this->files('tests')) as $file) {
            if (preg_match_all(self::CLASS_DECLARATION, $this->read($file)) !== 1) {
                $violations[] = $this->relative($file);
            }
        }

        self::assertSame([], $violations);
    }

    #[Test]
    public function strictTypesEverywhere(): void
    {
        $violations = [];
        foreach (array_merge($this->files('src'), $this->files('tests')) as $file) {
            if (!str_contains($this->read($file), 'declare(strict_types=1);')) {
                $violations[] = $this->relative($file);
            }
        }

        self::assertSame([], $violations);
    }

    #[Test]
    public function noInterfaceSuffixOrVagueNames(): void
    {
        $violations = [];
        foreach ($this->files('src') as $file) {
            preg_match_all(self::CLASS_DECLARATION, $this->read($file), $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                if (preg_match('/(?:Interface|Manager|Helper|Utils?)$/', $match[3]) === 1) {
                    $violations[] = $match[3];
                }
            }
        }

        self::assertSame([], $violations);
    }

    #[Test]
    public function noMagicPropertyAccessors(): void
    {
        self::assertSame([], $this->filesMatching('src', '/function\s+__(?:get|set|isset|unset)\s*\(/'));
    }

    #[Test]
    public function spanStatusIsNeverAString(): void
    {
        self::assertSame([], $this->filesMatching('src', '/setStatus\(\s*[\'"]/'));
    }

    // ── Structure ────────────────────────────────────────────────────────

    #[Test]
    public function contractsAreInterfaces(): void
    {
        foreach ($this->files('src/Contract') as $file) {
            self::assertTrue(interface_exists($this->className($file)), $this->relative($file));
        }
    }

    #[Test]
    public function exceptionsExposeStaticFactories(): void
    {
        foreach ($this->exceptionFiles() as $file) {
            self::assertStringContainsString('public static function', $this->read($file), $this->relative($file));
            self::assertMatchesRegularExpression('/private function __construct\(string \$message(?:, \?\\\\Throwable \$previous = null)?\)/', $this->read($file), $this->relative($file) . ': a private constructor that fixes the code (ADR-024)');
        }
    }

    #[Test]
    public function eachExceptionImplementsExactlyOneContractFamily(): void
    {
        foreach ($this->exceptionFiles() as $file) {
            $class = new \ReflectionClass($this->className($file));
            self::assertTrue($class->implementsInterface(ExceptionInterface::class), $class->getName());
            self::assertFalse($class->isAbstract(), $class->getName());

            $families = array_filter(self::FAMILIES, $class->implementsInterface(...));
            self::assertCount(1, $families, "{$class->getShortName()} must implement exactly one family");
        }
    }

    #[Test]
    public function eachExceptionExtendsAKaririCodeExceptionBaseAndTakesItsCodeFromObCode(): void
    {
        foreach ($this->exceptionFiles() as $file) {
            $class = new \ReflectionClass($this->className($file));
            $base = $class->getParentClass();

            self::assertNotFalse($base, $class->getName());
            self::assertSame('KaririCode\\Exception', $base->getNamespaceName(), "{$class->getShortName()} extends a kariricode/exception family base (ADR-021)");
            self::assertSame([], $class->getReflectionConstants(), "{$class->getShortName()}: codes live in ObCode, not in class constants");
            self::assertSame(1, preg_match_all('/parent::__construct\(errorCode: ObCode::\w+, /', $this->read($file)), "{$class->getShortName()}: the constructor fixes one ObCode case (ADR-024)");
            self::assertDoesNotMatchRegularExpression('/new self\(\s*+ObCode::/', $this->read($file), "{$class->getShortName()}: a named constructor never picks the code");
        }

        $others = array_diff(array_map($this->relative(...), $this->files('src/Exception')), array_map($this->relative(...), $this->exceptionFiles()));
        self::assertSame(['src/Exception/ObCode.php'], array_values($others), 'src/Exception holds the exceptions and their code table');
    }

    #[Test]
    public function noMutableStaticState(): void
    {
        foreach ($this->files('src') as $file) {
            self::assertDoesNotMatchRegularExpression('/^\s*(?:(?:public|protected|private)\s+)?static\s+(?!function\b|fn\b)[\w?\\\\|]*\s*\$/m', $this->read($file), '§12: ' . $this->relative($file));
        }
    }

    #[Test]
    public function noDuckTyping(): void
    {
        foreach ($this->files('src') as $file) {
            $source = $this->read($file);
            self::assertStringNotContainsString('method_exists(', $source, '§31: ' . $this->relative($file));
            self::assertDoesNotMatchRegularExpression('/is_callable\(\s*\[/', $source, '§31: ' . $this->relative($file));
        }
    }

    #[Test]
    public function rootQualityConfigurationIsPresentAndTheLockIsCommitted(): void
    {
        foreach (['phpstan.neon', 'psalm.xml', 'phpunit.xml.dist', '.php-cs-fixer.dist.php', 'infection.json5', 'devkit.php', 'composer.lock'] as $config) {
            self::assertFileExists(self::ROOT . '/' . $config, '§31');
        }
        self::assertStringNotContainsString('composer.lock', (string) @file_get_contents(self::ROOT . '/.gitignore'), '§32');
    }

    #[Test]
    public function kaririCodeDevkitInstallsThePinnedToolchain(): void
    {
        $devkit = require self::ROOT . '/devkit.php';
        self::assertIsArray($devkit);
        self::assertTrue($devkit['root_configs'] ?? false, 'kcode runs the configs committed at the root (§31, ADR-020)');

        $tools = $devkit['tools'] ?? null;
        self::assertIsArray($tools);
        foreach (['phpunit', 'phpstan', 'psalm', 'php-cs-fixer', 'infection/infection'] as $tool) {
            self::assertArrayHasKey($tool, $tools);
            self::assertIsString($tools[$tool]);
            self::assertMatchesRegularExpression('/\A\d+\.\d+\.\d+\z/', $tools[$tool], "§32: {$tool} is pinned to one version");
        }

        self::assertArrayNotHasKey('tomasvotruba/cognitive-complexity', $tools);
        self::assertStringNotContainsString('"tomasvotruba/cognitive-complexity"', $this->read(self::ROOT . '/devkit.lock'));
        self::assertStringContainsString('.kcode/cognitive/extension.neon', $this->read(self::ROOT . '/phpstan.neon'));
        self::assertFileExists(self::ROOT . '/.kcode/cognitive/extension.neon');

        $development = self::path($this->composer(), 'require-dev');
        self::assertIsArray($development);
        self::assertSame(['kariricode/http'], array_keys($development), 'the tools come from devkit.php; require-dev keeps kariricode/http, for the PSR-7 messages and the PSR-18 interfaces the tests use (ADR-023)');
    }

    /** Registry block 8200–8249 (CODE-BLOCKS.md of kariricode/exception). */
    #[Test]
    public function errorCodesStayInTheComponentRange(): void
    {
        foreach (ObCode::cases() as $code) {
            self::assertTrue(ObCode::block()->contains($code->value), "ObCode::{$code->name} sits in 8200–8249");
            self::assertNotContains($code->value, self::RETIRED_CODES, 'Retired codes are never reused');
        }
    }

    #[Test]
    public function samplersAndPropagatorsImplementTheirContracts(): void
    {
        foreach (glob(self::ROOT . '/src/Core/Sampling/*Sampler.php') ?: [] as $file) {
            self::assertContains(Sampler::class, class_implements($this->className($file)) ?: []);
        }
        foreach ($this->files('src/Core/Tracing/Propagator') as $file) {
            self::assertContains(Propagator::class, class_implements($this->className($file)) ?: []);
        }
    }

    #[Test]
    public function composerRequiresTheContractPackage(): void
    {
        self::assertIsString(self::path($this->composer(), 'require', 'kariricode/contract'));
    }

    #[Test]
    public function requiredDirectoriesExist(): void
    {
        foreach (['src/Contract', 'src/Core', 'src/Core/Tracing', 'src/Core/Metrics', 'src/Core/Logging', 'src/Core/Exporter', 'src/Integration', 'src/Attribute', 'src/Provider', 'docs/adr', 'docs/spec'] as $directory) {
            self::assertDirectoryExists(self::ROOT . '/' . $directory);
        }
    }

    // ── Spec V4.3.3 §17 and §30 ──────────────────────────────────────────

    #[Test]
    public function docblocksMeetTheFiveCommentCriteria(): void
    {
        foreach ($this->files('src') as $file) {
            $doc = (string) new \ReflectionClass($this->className($file))->getDocComment();
            $summary = trim((string) preg_replace('#^/\*\*\s*\*\s*#', '', $doc));

            self::assertNotSame('', $doc, $this->relative($file) . ': C1 domain role');
            self::assertDoesNotMatchRegularExpression('/^(Represents|This (class|interface|enum|trait)|Class|Interface)\b/', $summary, $this->relative($file) . ': C1 states a role');

            foreach (self::COMMENT_MARKERS as $marker) {
                self::assertStringContainsString($marker, $doc, $this->relative($file));
            }
        }
    }

    #[Test]
    public function callsWithThreeOrMoreArgumentsNameThem(): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        $offenders = [];
        $checked = 0;

        foreach ($this->files('src') as $file) {
            foreach ($finder->findInstanceOf($parser->parse($this->read($file)) ?? [], Node\Expr\CallLike::class) as $call) {
                if ($call->isFirstClassCallable() || count($call->getArgs()) < 3 || self::isFormatCall($call)) {
                    continue;
                }

                ++$checked;
                foreach ($call->getArgs() as $argument) {
                    if ($argument->name === null && !$argument->unpack) {
                        $offenders[] = $this->relative($file) . ':' . $call->getStartLine();

                        break;
                    }
                }
            }
        }

        self::assertGreaterThan(0, $checked);
        self::assertSame([], $offenders, '§30: name the arguments of every call with three or more');
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** sprintf() and its kin take a format and its values: naming them adds nothing, and dynamic calls cannot be named. */
    private static function isFormatCall(Node\Expr\CallLike $call): bool
    {
        return $call instanceof Node\Expr\FuncCall
            && (!$call->name instanceof Node\Name || in_array(needle: $call->name->toLowerString(), haystack: ['sprintf', 'printf', 'vsprintf'], strict: true));
    }

    /** @return list<string> */
    private function files(string $directory): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::ROOT . '/' . $directory, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    /** @return list<string> */
    private function exceptionFiles(): array
    {
        return array_values(array_filter($this->files('src/Exception'), static fn(string $file): bool => str_ends_with($file, 'Exception.php')));
    }

    /** @return list<string> */
    private function filesMatching(string $directory, string $pattern): array
    {
        return array_values(array_map(
            $this->relative(...),
            array_filter($this->files($directory), fn(string $file): bool => preg_match($pattern, $this->read($file)) === 1),
        ));
    }

    private function read(string $path): string
    {
        $content = file_get_contents($path);

        return $content !== false ? $content : self::fail("Cannot read {$path}");
    }

    private function relative(string $path): string
    {
        return ltrim(substr($path, strlen(self::ROOT)), '/');
    }

    /** @return class-string */
    private function className(string $file): string
    {
        $relative = substr($this->relative($file), strlen('src/'), -strlen('.php'));
        $class = 'KaririCode\\Observability\\' . str_replace('/', '\\', $relative);

        return class_exists($class) || interface_exists($class) ? $class : self::fail("Not autoloadable: {$class}");
    }

    private function composer(): mixed
    {
        return json_decode($this->read(self::ROOT . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function path(mixed $data, string ...$keys): mixed
    {
        foreach ($keys as $key) {
            if (!is_array($data) || !array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return $data;
    }
}
