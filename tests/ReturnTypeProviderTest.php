<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests;

use PhpParser\Node\Expr\FuncCall;
use Psalm\Plugin\EventHandler\Event\FunctionReturnTypeProviderEvent;
use Rasuvaeff\Understudy\Psalm\BuilderReturnType;
use Rasuvaeff\Understudy\Psalm\StaticBuilderReturnType;
use Rasuvaeff\Understudy\Psalm\Tests\Support\HookEnvironment;
use Rasuvaeff\Understudy\Understudy;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(BuilderReturnType::class)]
#[Covers(StaticBuilderReturnType::class)]
final class ReturnTypeProviderTest
{
    public function registersOnlyTheFactoriesItCanRefine(): void
    {
        Assert::same(BuilderReturnType::getFunctionIds(), ['rasuvaeff\\understudy\\when', 'rasuvaeff\\understudy\\expect']);
        Assert::same(StaticBuilderReturnType::getClassLikeNames(), [Understudy::class]);
    }

    public function unknownFunctionsAndCallsWithNoSpecificationKeepTheirDeclaredType(): void
    {
        $env = new HookEnvironment('other();');
        Assert::instanceOf($env->expression, FuncCall::class);
        foreach (['other', 'rasuvaeff\\understudy\\when', 'rasuvaeff\\understudy\\expect'] as $name) {
            $event = new FunctionReturnTypeProviderEvent($env->source, $name, $env->expression, $env->context, $env->location());
            Assert::null(BuilderReturnType::getFunctionReturnType($event));
        }
    }

    public function unknownStaticMethodsKeepTheirDeclaredType(): void
    {
        $env = new HookEnvironment('Fixture::unrelated();');

        Assert::null(StaticBuilderReturnType::getMethodReturnType($env->method('unrelated')));
    }
}
