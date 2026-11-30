<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests\Internal;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use Psalm\Type\Atomic\TNamedObject;
use Rasuvaeff\Understudy\Psalm\Internal\DoubleType;
use Rasuvaeff\Understudy\Psalm\Tests\Support\HookEnvironment;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(DoubleType::class)]
final class DoubleTypeTest
{
    #[DataProvider('arguments')]
    public function onlyKnownPositionalLiteralContractsProduceAnIntersection(string $code, ?string $expected): void
    {
        $env = new HookEnvironment($code);
        $env->scan('namespace DoubleTypes; interface A {} interface B {} class C {}');
        Assert::instanceOf($env->expression, StaticCall::class);
        $type = DoubleType::of($env->expression->getArgs(), $env->codebase);

        Assert::same($type?->getId(), $expected);
        if ($type instanceof \Psalm\Type\Union) {
            $atomic = $type->getSingleAtomic();
            Assert::instanceOf($atomic, TNamedObject::class);
            Assert::same(array_keys($atomic->extra_types), ['doubletypes\\b']);
            Assert::false($atomic->is_static);
            Assert::false($atomic->definite_class);
        }
    }

    public static function arguments(): iterable
    {
        yield 'two interfaces' => ['U::for(DoubleTypes\\A::class, DoubleTypes\\B::class);', 'DoubleTypes\\A&DoubleTypes\\B'];
        yield 'class and interface' => ['U::for(DoubleTypes\\C::class, DoubleTypes\\B::class);', 'DoubleTypes\\C&DoubleTypes\\B'];
        yield 'one target' => ['U::for(DoubleTypes\\A::class);', null];
        yield 'none' => ['U::for();', null];
        yield 'dynamic target' => ['U::for($class, DoubleTypes\\B::class);', null];
        yield 'unknown target' => ['U::for(Unknown::class, DoubleTypes\\B::class);', null];
        yield 'class as second contract' => ['U::for(DoubleTypes\\A::class, DoubleTypes\\C::class);', null];
        yield 'unknown second contract' => ['U::for(DoubleTypes\\A::class, Unknown::class);', null];
        yield 'special class' => ['U::for(self::class, DoubleTypes\\B::class);', null];
        yield 'constant' => ['U::for(DoubleTypes\\A::NAME, DoubleTypes\\B::class);', null];
        yield 'named' => ['U::for(target: DoubleTypes\\A::class, other: DoubleTypes\\B::class);', null];
        yield 'unpacked' => ['U::for(...$targets, DoubleTypes\\B::class);', null];
    }

    public function dynamicConstantMembersAreNotGuessed(): void
    {
        $env = new HookEnvironment('U::for(DoubleTypes\\A::class, DoubleTypes\\B::class);');
        $env->scan('namespace DoubleTypes; interface A {} interface B {}');
        $value = new \PhpParser\Node\Expr\ClassConstFetch(new \PhpParser\Node\Name('DoubleTypes\\A'), new Variable('member'));

        Assert::null(DoubleType::of([new Arg($value), new Arg(new Variable('second'))], $env->codebase));
    }
    public function aLeadingSeparatorIsRemovedAndBadResolverMetadataIsIgnored(): void
    {
        $env = new HookEnvironment('U::for(DoubleTypes\\A::class, DoubleTypes\\B::class);');
        $env->scan('namespace DoubleTypes; interface A {} interface B {}');
        $arguments = $env->expression->getArgs();
        $arguments[0]->value->class->setAttribute('resolvedName', '\\DoubleTypes\\A');
        $arguments[1]->value->class->setAttribute('resolvedName', 7);

        Assert::same(DoubleType::of($arguments, $env->codebase)?->getId(), 'DoubleTypes\\A&DoubleTypes\\B');
    }

    public function aLiteralClassNameCannotBeUnpackedEvenWithAValidSecondContract(): void
    {
        $env = new HookEnvironment('U::for(DoubleTypes\\A::class, DoubleTypes\\B::class);');
        $env->scan('namespace DoubleTypes; interface A {} interface B {}');
        $arguments = $env->expression->getArgs();
        $arguments[0]->unpack = true;

        Assert::null(DoubleType::of($arguments, $env->codebase));
    }

}
