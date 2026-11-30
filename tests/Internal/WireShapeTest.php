<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests\Internal;

use PhpParser\Node\Expr\StaticCall;
use Psalm\Type;
use Psalm\Type\Atomic\TKeyedArray;
use Rasuvaeff\Understudy\Psalm\Internal\WireShape;
use Rasuvaeff\Understudy\Psalm\Tests\Support\HookEnvironment;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(WireShape::class)]
final class WireShapeTest
{
    private const string CONTRACTS = <<<'CODE'
        namespace WireTypes;
        interface Repo {}
        interface Clock {}
        class Value {}
        class Service { public function __construct(Repo $repo, Clock $clock) {} }
        class EmptyService {}
        class Scalars { public function __construct(int $count) {} }
        class ScalarThenRepo { public function __construct(int $count, Repo $repo) {} }
        class UntypedThenRepo { public function __construct($value, Repo $repo) {} }
        class Untyped { public function __construct($value) {} }
        class OptionalClass { public function __construct(?Value $value = null) {} }
        class OptionalInterface { public function __construct(?Repo $repo = null) {} }
        class Intersection { public function __construct(Repo&Clock $repo) {} }
        class OptionalIntersection { public function __construct((Repo&Value)|null $repo = null) {} }
        class OptionalInterfaces { public function __construct((Repo&Clock)|null $repo = null) {} }
        class Ambiguous { public function __construct(Repo|Clock $repo) {} }
        class Variadic { public function __construct(Repo ...$repo) {} }
        CODE;

    #[DataProvider('shapes')]
    public function reportsExactlyTheDoublesThatCanBeReturned(string $class, ?string $overrides, ?array $expected): void
    {
        $env = new HookEnvironment('U::wire(WireTypes\\' . $class . '::class, $overrides);');
        $env->scan(self::CONTRACTS);
        Assert::instanceOf($env->expression, StaticCall::class);
        $arguments = $env->expression->getArgs();
        if ($overrides === 'absent') {
            $arguments = [$arguments[0]];
        } elseif ($overrides !== null) {
            $env->types->setType($arguments[1]->value, Type::parseString($overrides));
        }
        $type = WireShape::of($arguments, $env->codebase, $env->types);
        if ($expected === null) {
            Assert::null($type);

            return;
        }
        Assert::true($type instanceof \Psalm\Type\Union);
        $shape = $type->getSingleAtomic();
        Assert::instanceOf($shape, TKeyedArray::class);
        Assert::same(array_keys($shape->properties), ['sut', 'doubles']);
        Assert::same($shape->properties['sut']->getId(), 'WireTypes\\' . $class);
        $doubles = $shape->properties['doubles']->getSingleAtomic();
        $actual = [];
        if ($doubles instanceof TKeyedArray) {
            foreach ($doubles->properties as $key => $value) {
                $actual[$key] = [$value->getId(), $value->possibly_undefined];
            }
        } else {
            Assert::same($shape->properties['doubles']->getId(), 'array<never, never>');
        }

        Assert::same($actual, $expected);
    }

    public static function shapes(): iterable
    {
        $both = ['repo' => ['WireTypes\\Repo', false], 'clock' => ['WireTypes\\Clock', false]];
        $possible = ['repo' => ['WireTypes\\Repo', true], 'clock' => ['WireTypes\\Clock', true]];
        yield 'no overrides' => ['Service', 'absent', $both];
        yield 'empty overrides' => ['Service', 'array<never, never>', $both];
        yield 'definite override' => ['Service', 'array{repo: mixed}', ['clock' => ['WireTypes\\Clock', false]]];
        yield 'optional override' => ['Service', 'array{repo?: mixed}', ['repo' => ['WireTypes\\Repo', true], 'clock' => ['WireTypes\\Clock', false]]];
        yield 'unknown node type' => ['Service', null, $possible];
        yield 'open array' => ['Service', 'array<string, mixed>', $possible];
        yield 'non-array type' => ['Service', 'mixed', $possible];
        yield 'union of disjoint keys' => ['Service', 'array{repo: mixed}|array{clock: mixed}', $possible];
        yield 'union with empty' => ['Service', 'array{repo: mixed}|array<never, never>', ['repo' => ['WireTypes\\Repo', true], 'clock' => ['WireTypes\\Clock', false]]];
        yield 'empty first union branch' => ['Service', 'array<never, never>|array{repo: mixed}', ['repo' => ['WireTypes\\Repo', true], 'clock' => ['WireTypes\\Clock', false]]];
        yield 'union common key' => ['Service', 'array{repo: mixed, one: mixed}|array{repo: mixed, two: mixed}', ['clock' => ['WireTypes\\Clock', false]]];
        yield 'unrelated key' => ['Service', 'array{other: mixed}', $both];
        yield 'optional class' => ['OptionalClass', 'absent', ['value' => ['WireTypes\\Value', true]]];
        yield 'optional interface' => ['OptionalInterface', 'absent', ['repo' => ['WireTypes\\Repo', false]]];
        yield 'intersection kept' => ['Intersection', 'absent', ['repo' => ['WireTypes\\Repo&WireTypes\\Clock', false]]];
        yield 'optional interfaces stay definite' => ['OptionalInterfaces', 'absent', ['repo' => ['WireTypes\\Repo&WireTypes\\Clock', false]]];
        yield 'optional intersection includes class' => ['OptionalIntersection', 'absent', ['repo' => ['WireTypes\\Repo&WireTypes\\Value', true]]];
        yield 'union refused' => ['Ambiguous', 'absent', null];
        yield 'overridden union' => ['Ambiguous', 'array{repo: mixed}', []];
        yield 'variadic omitted' => ['Variadic', 'absent', []];
        yield 'no constructor' => ['EmptyService', 'absent', null];
        yield 'scalar before object' => ['ScalarThenRepo', 'absent', ['repo' => ['WireTypes\\Repo', false]]];
        yield 'untyped before object' => ['UntypedThenRepo', 'absent', ['repo' => ['WireTypes\\Repo', false]]];
        yield 'no object parameters' => ['Scalars', 'absent', null];
        yield 'no declared parameter type' => ['Untyped', 'absent', null];
        yield 'unknown class' => ['Unknown', 'absent', null];
    }

    #[DataProvider('unknownInputs')]
    public function uncertainInputsLeaveTheDeclaredTypeAlone(string $code): void
    {
        $env = new HookEnvironment($code);
        $env->scan(self::CONTRACTS);
        Assert::instanceOf($env->expression, StaticCall::class);

        Assert::null(WireShape::of($env->expression->getArgs(), $env->codebase, $env->types));
    }

    public static function unknownInputs(): iterable
    {
        yield 'none' => ['U::wire();'];
        yield 'variable class' => ['U::wire($class);'];
        yield 'empty string' => ['U::wire(\'\');'];
        yield 'other class constant' => ['U::wire(WireTypes\\Service::NAME);'];
        yield 'dynamic class' => ['U::wire($class::class);'];
    }

    public function aLiteralStringClassAndNamedOverridesKeepTheirMeaning(): void
    {
        $env = new HookEnvironment('U::wire(\'WireTypes\\Service\', overrides: $overrides);');
        $env->scan(self::CONTRACTS);
        $arguments = $env->expression->getArgs();
        $env->types->setType($arguments[1]->value, Type::parseString('array{repo: mixed}'));
        $type = WireShape::of($arguments, $env->codebase, $env->types);

        Assert::same($type?->getId(), 'array{doubles: array{clock: WireTypes\\Clock}, sut: WireTypes\\Service}');
    }
    public function unpackedArgumentsLeaveEveryPossibleOverrideOptional(): void
    {
        $env = new HookEnvironment('U::wire(WireTypes\\Service::class, ...$overrides);');
        $env->scan(self::CONTRACTS);
        $type = WireShape::of($env->expression->getArgs(), $env->codebase, $env->types);

        Assert::same($type?->getId(), 'array{doubles: array{clock?: WireTypes\\Clock, repo?: WireTypes\\Repo}, sut: WireTypes\\Service}');
    }

    public function aNonOverrideNamedArgumentDoesNotChangeTheShape(): void
    {
        $env = new HookEnvironment('U::wire(WireTypes\\Service::CLASS, unrelated: $other);');
        $env->scan(self::CONTRACTS);
        $env->expression->getArgs()[0]->value->class->setAttribute('resolvedName', 7);
        $type = WireShape::of($env->expression->getArgs(), $env->codebase, $env->types);

        Assert::same($type?->getId(), 'array{doubles: array{clock: WireTypes\\Clock, repo: WireTypes\\Repo}, sut: WireTypes\\Service}');
    }

}
