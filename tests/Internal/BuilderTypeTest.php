<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests\Internal;

use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\NodeFinder;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;
use Rasuvaeff\Understudy\Psalm\Internal\BuilderType;
use Rasuvaeff\Understudy\Psalm\Tests\Support\HookEnvironment;
use Rasuvaeff\Understudy\WhenBuilder;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(BuilderType::class)]
final class BuilderTypeTest
{
    #[DataProvider('specifications')]
    public function refinesOnlyAResolvedMethodsDeclaredReturnType(string $code, ?string $receiver, ?string $expected): void
    {
        $env = new HookEnvironment($code);
        $env->scan('namespace BuilderTypes; interface Contract { public function name(): string; public function unknown(); } interface Other {}');
        foreach ((new NodeFinder())->findInstanceOf([$env->expression], MethodCall::class) as $call) {
            if ($receiver !== null) {
                $env->types->setType($call->var, new Union([new TNamedObject($receiver)]));
            }
        }
        Assert::instanceOf($env->expression, StaticCall::class);
        $type = BuilderType::of($env->expression->getArgs(), WhenBuilder::class, $env->context, $env->codebase, $env->types);

        Assert::same($type?->getId(), $expected);
    }

    public static function specifications(): iterable
    {
        $typed = \Rasuvaeff\Understudy\WhenBuilder::class . '<string>';
        yield 'declared' => ['U::when(fn() => $double->name());', 'BuilderTypes\\Contract', $typed];
        yield 'property receiver' => ['U::when(fn() => $this->double->name());', 'BuilderTypes\\Contract', $typed];
        yield 'no argument' => ['U::when();', null, null];
        yield 'not a closure' => ['U::when($callback);', null, null];
        yield 'not a call' => ['U::when(fn() => 1);', null, null];
        yield 'static body' => ['U::when(fn() => Other::name());', null, null];
        yield 'dynamic body' => ['U::when(fn() => $double->$method());', 'BuilderTypes\\Contract', null];
        yield 'unknown receiver' => ['U::when(fn() => $double->name());', null, null];
        yield 'unknown method' => ['U::when(fn() => $double->missing());', 'BuilderTypes\\Contract', null];
        yield 'undeclared return' => ['U::when(fn() => $double->unknown());', 'BuilderTypes\\Contract', null];
    }

    public function triesEveryReceiverContractAndPreservesTheBuilderClass(): void
    {
        $env = new HookEnvironment('U::when(fn() => $double->name());');
        $env->scan('namespace BuilderTypes; interface Contract { public function name(): string; } interface Other {}');
        $call = (new NodeFinder())->findFirstInstanceOf([$env->expression], MethodCall::class);
        $env->types->setType($call->var, new Union([new TNamedObject('BuilderTypes\\Other', extra_types: ['contract' => new TNamedObject('BuilderTypes\\Contract')])]));
        $type = BuilderType::of($env->expression->getArgs(), \Rasuvaeff\Understudy\ExpectBuilder::class, $env->context, $env->codebase, $env->types);

        Assert::same($type?->getId(), \Rasuvaeff\Understudy\ExpectBuilder::class . '<string>');
    }
}
