<?php

declare(strict_types=1);

/**
 * Complexity gate (Spec V4.3.3 §13) of this package.
 *
 * Budgets per method or function: cyclomatic ≤ 10, cognitive ≤ 15,
 * nesting ≤ 3, parameters ≤ 4. Data carriers — final readonly classes whose
 * constructor only promotes properties — and attribute classes are exempt
 * from the parameter budget, because their parameters are their fields.
 * More than 10 public methods in a class is reported, not failed (soft).
 *
 * Known breaches live in tools/complexity-baseline.json. The gate fails on
 * a breach missing from the baseline, on a value above its baseline, and
 * on a baseline entry that no longer breaches, so the baseline only shrinks.
 *
 * Cyclomatic follows McCabe (1976) with boolean operators, `??` and match
 * arms as decisions; cognitive follows SonarSource's specification
 * (G. A. Campbell, 2018) without the recursion increment. Both are measured
 * on the AST (nikic/php-parser) and approximate the tools the Spec names.
 * Methods of anonymous classes are measured on their own, not as part of
 * the method that declares them.
 *
 * Usage: php tools/complexity.php src [--update-baseline]
 */

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

require getenv('KARIRICODE_AUTOLOAD') ?: __DIR__ . '/../vendor/autoload.php';

const BUDGETS = ['cyclomatic' => 10, 'cognitive' => 15, 'nesting' => 3, 'parameters' => 4];
const PUBLIC_METHODS_SOFT_BUDGET = 10;
const BASELINE = __DIR__ . '/complexity-baseline.json';

/** @return list<Node> children of a node, skipping nested class declarations */
function children(Node $node): array
{
    $children = [];
    foreach ($node->getSubNodeNames() as $name) {
        $value = $node->$name;
        foreach (is_array($value) ? $value : [$value] as $child) {
            if ($child instanceof Node && !$child instanceof Stmt\Class_) {
                $children[] = $child;
            }
        }
    }

    return $children;
}

function decisions(Node $node): int
{
    $count = match (true) {
        $node instanceof Stmt\If_, $node instanceof Stmt\ElseIf_, $node instanceof Stmt\For_,
        $node instanceof Stmt\Foreach_, $node instanceof Stmt\While_, $node instanceof Stmt\Do_,
        $node instanceof Stmt\Catch_, $node instanceof Expr\Ternary,
        $node instanceof Expr\BinaryOp\BooleanAnd, $node instanceof Expr\BinaryOp\BooleanOr,
        $node instanceof Expr\BinaryOp\LogicalAnd, $node instanceof Expr\BinaryOp\LogicalOr,
        $node instanceof Expr\BinaryOp\LogicalXor, $node instanceof Expr\BinaryOp\Coalesce => 1,
        $node instanceof Stmt\Case_ => $node->cond === null ? 0 : 1,
        $node instanceof Node\MatchArm => $node->conds === null ? 0 : count($node->conds),
        default => 0,
    };

    foreach (children($node) as $child) {
        $count += decisions($child);
    }

    return $count;
}

function booleanKind(Node $node): ?string
{
    return match (true) {
        $node instanceof Expr\BinaryOp\BooleanAnd, $node instanceof Expr\BinaryOp\LogicalAnd => 'and',
        $node instanceof Expr\BinaryOp\BooleanOr, $node instanceof Expr\BinaryOp\LogicalOr => 'or',
        $node instanceof Expr\BinaryOp\LogicalXor => 'xor',
        default => null,
    };
}

/** @param array<Node|null>|Node|null $nodes */
function cognitive(array|Node|null $nodes, int $nesting, ?string $sequence = null): int
{
    $score = 0;
    foreach (is_array($nodes) ? $nodes : [$nodes] as $node) {
        if ($node instanceof Node) {
            $score += cognitiveNode($node, $nesting, $sequence);
        }
    }

    return $score;
}

function cognitiveNode(Node $node, int $nesting, ?string $sequence): int
{
    $kind = booleanKind($node);
    if ($kind !== null) {
        return ($kind === $sequence ? 0 : 1) + cognitive([$node->left, $node->right], $nesting, $kind);
    }

    return match (true) {
        $node instanceof Stmt\If_ => 1 + $nesting + cognitive($node->cond, $nesting)
            + cognitive($node->stmts, $nesting + 1)
            + array_sum(array_map(static fn(Stmt\ElseIf_ $elseIf): int => 1 + cognitive($elseIf->cond, $nesting)
                + cognitive($elseIf->stmts, $nesting + 1), $node->elseifs))
            + ($node->else === null ? 0 : 1 + cognitive($node->else->stmts, $nesting + 1)),
        $node instanceof Stmt\For_, $node instanceof Stmt\Foreach_, $node instanceof Stmt\While_,
        $node instanceof Stmt\Do_, $node instanceof Stmt\Switch_, $node instanceof Expr\Match_,
        $node instanceof Expr\Ternary => 1 + $nesting + nestedBodies($node, $nesting),
        $node instanceof Stmt\TryCatch => cognitive($node->stmts, $nesting)
            + array_sum(array_map(static fn(Stmt\Catch_ $catch): int => 1 + $nesting + cognitive($catch->stmts, $nesting + 1), $node->catches))
            + ($node->finally === null ? 0 : cognitive($node->finally->stmts, $nesting)),
        $node instanceof Expr\Closure, $node instanceof Expr\ArrowFunction => cognitive(children($node), $nesting + 1),
        default => cognitive(children($node), $nesting),
    };
}

function nestedBodies(Node $node, int $nesting): int
{
    $score = 0;
    foreach (children($node) as $child) {
        $isBody = $child instanceof Stmt || $child instanceof Node\MatchArm || $child instanceof Stmt\Case_;
        $score += cognitive($child, $isBody ? $nesting + 1 : $nesting);
    }

    return $score;
}

function depth(Node $node, int $level = 0): int
{
    $opens = $node instanceof Stmt\If_ || $node instanceof Stmt\ElseIf_ || $node instanceof Stmt\Else_
        || $node instanceof Stmt\For_ || $node instanceof Stmt\Foreach_ || $node instanceof Stmt\While_
        || $node instanceof Stmt\Do_ || $node instanceof Stmt\Switch_ || $node instanceof Stmt\Catch_
        || $node instanceof Expr\Match_ || $node instanceof Expr\Closure || $node instanceof Expr\ArrowFunction;
    // elseif/else sit beside their if, not inside it
    $inner = $node instanceof Stmt\ElseIf_ || $node instanceof Stmt\Else_ ? $level : ($opens ? $level + 1 : $level);
    $max = $inner;
    foreach (children($node) as $child) {
        $childLevel = ($child instanceof Stmt\ElseIf_ || $child instanceof Stmt\Else_) ? $level : $inner;
        $max = max($max, depth($child, $childLevel));
    }

    return $max;
}

function isParameterExempt(Stmt\ClassLike $class, Stmt\ClassMethod $method): bool
{
    foreach ($class->attrGroups as $group) {
        foreach ($group->attrs as $attribute) {
            if ($attribute->name->toString() === 'Attribute') {
                return true;
            }
        }
    }
    if ($method->name->toString() !== '__construct' || !$class instanceof Stmt\Class_) {
        return false;
    }
    if (!$class->isFinal() || !$class->isReadonly()) {
        return false;
    }
    foreach ($method->params as $parameter) {
        if ($parameter->flags === 0) {
            return false;
        }
    }

    return true;
}

/** @return array{breaches: array<string, array<string, int>>, soft: list<string>} */
function analyse(string $directory): array
{
    $parser = new ParserFactory()->createForNewestSupportedVersion();
    $collector = new class extends NodeVisitorAbstract {
        /** @var array<string, array<string, int>> */
        public array $breaches = [];
        /** @var list<string> */
        public array $soft = [];
        /** @var list<array{string, Stmt\ClassLike}> */
        private array $classes = [];

        public function enterNode(Node $node): null
        {
            if ($node instanceof Stmt\ClassLike) {
                $name = $node->namespacedName?->toString()
                    ?? (($this->classes === [] ? 'global' : end($this->classes)[0]) . '@anonymous');
                $this->classes[] = [$name, $node];
                $public = count(array_filter($node->getMethods(), static fn(Stmt\ClassMethod $m): bool => $m->isPublic() && $m->name->toString() !== '__construct'));
                if ($public > PUBLIC_METHODS_SOFT_BUDGET) {
                    $this->soft[] = "{$name} has {$public} public methods (soft budget " . PUBLIC_METHODS_SOFT_BUDGET . ')';
                }
            }
            if ($node instanceof Stmt\ClassMethod && $this->classes !== [] && $node->stmts !== null) {
                [$className, $class] = end($this->classes);
                $metrics = [
                    'cyclomatic' => 1 + array_sum(array_map(decisions(...), $node->stmts)),
                    'cognitive'  => cognitive($node->stmts, 0),
                    'nesting'    => max([0, ...array_map(static fn(Node $statement): int => depth($statement), $node->stmts)]),
                    'parameters' => isParameterExempt($class, $node) ? 0 : count($node->params),
                ];
                $over = array_filter($metrics, static fn(int $value, string $metric): bool => $value > BUDGETS[$metric], ARRAY_FILTER_USE_BOTH);
                if ($over !== []) {
                    $this->breaches["{$className}::{$node->name->toString()}"] = $over;
                }
            }

            return null;
        }

        public function leaveNode(Node $node): null
        {
            if ($node instanceof Stmt\ClassLike) {
                array_pop($this->classes);
            }

            return null;
        }
    };

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $traverser = new NodeTraverser(new NameResolver(), $collector);
        $traverser->traverse($parser->parse((string) file_get_contents($file->getPathname())) ?? []);
    }
    ksort($collector->breaches);

    return ['breaches' => $collector->breaches, 'soft' => $collector->soft];
}

$directory = $argv[1] ?? 'src';
$result = analyse($directory);

if (in_array('--update-baseline', $argv, true)) {
    file_put_contents(BASELINE, json_encode($result['breaches'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    fwrite(STDOUT, sprintf("Baseline written: %d entries\n", count($result['breaches'])));
    exit(0);
}

/** @var array<string, array<string, int>> $baseline */
$baseline = is_file(BASELINE) ? (array) json_decode((string) file_get_contents(BASELINE), true) : [];
$failures = [];
foreach ($result['breaches'] as $function => $metrics) {
    foreach ($metrics as $metric => $value) {
        $allowed = $baseline[$function][$metric] ?? null;
        if ($allowed === null || $value > $allowed) {
            $failures[] = sprintf('%s: %s %d exceeds %d%s', $function, $metric, $value, BUDGETS[$metric], $allowed === null ? '' : " (baseline {$allowed})");
        }
    }
}
foreach ($baseline as $function => $metrics) {
    foreach ($metrics as $metric => $value) {
        $now = $result['breaches'][$function][$metric] ?? null;
        if ($now === null || $now < $value) {
            $failures[] = sprintf('%s: %s improved to %s; lower or remove its baseline entry', $function, $metric, $now ?? 'within budget');
        }
    }
}

foreach ($result['soft'] as $warning) {
    fwrite(STDOUT, "soft: {$warning}\n");
}
fwrite(STDOUT, sprintf("Complexity: %d breach(es) in baseline, %d failure(s)\n", count($result['breaches']), count($failures)));
foreach ($failures as $failure) {
    fwrite(STDERR, "  {$failure}\n");
}

exit($failures === [] ? 0 : 1);
