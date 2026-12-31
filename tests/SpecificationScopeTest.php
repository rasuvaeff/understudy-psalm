<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests;

use Rasuvaeff\Understudy\Psalm\SpecificationScope;
use Rasuvaeff\Understudy\Psalm\Tests\Support\HookEnvironment;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(SpecificationScope::class)]
final class SpecificationScopeTest
{
    #[DataProvider('calls')]
    public function recordsOnlyResolvedSpecificationMatcherAndRestCalls(string $code, bool $specification, bool $matcher, bool $rest): void
    {
        $env = new HookEnvironment($code);
        $file = $env->source->getFilePath();
        $start = $env->expression->getStartFilePos();
        $end = $env->expression->getEndFilePos();

        Assert::null(SpecificationScope::beforeExpressionAnalysis($env->before()));
        foreach ([[SpecificationScope::index(), $specification], [SpecificationScope::matcherCalls(), $matcher], [SpecificationScope::restCalls(), $rest]] as [$index, $expected]) {
            Assert::same($index->covers($file, $start), $expected);
            Assert::same($index->covers($file, $end), $expected);
            Assert::false($index->covers($file, $start - 1));
            Assert::false($index->covers($file, $end + 1));
            Assert::false($index->covers('other.php', $start));
        }
    }

    public static function calls(): iterable
    {
        yield 'literal' => ['7;', false, false, false];
        yield 'function' => ['\\Rasuvaeff\\Understudy\\when(fn() => $x->go());', true, false, false];
        yield 'aliased function' => ['use function Rasuvaeff\\Understudy\\expect as setup; setup(fn() => $x->go());', true, false, false];
        yield 'static' => ['\\Rasuvaeff\\Understudy\\Understudy::when(fn() => $x->go());', true, false, false];
        yield 'alias' => ['use ' . \Rasuvaeff\Understudy\Understudy::class . ' as U; U::expect(fn() => $x->go());', true, false, false];
        yield 'dynamic function' => ['$call();', false, false, false];
        yield 'dynamic class' => ['$class::when();', false, false, false];
        yield 'dynamic method' => ['\\Rasuvaeff\\Understudy\\Understudy::$method();', false, false, false];
        yield 'foreign function' => ['Other\\when();', false, false, false];
        yield 'foreign static' => ['Other::when();', false, false, false];
        yield 'matcher' => ['\\Rasuvaeff\\Understudy\\Arg::int();', false, true, false];
        yield 'mixed case captor factory' => ['\\Rasuvaeff\\Understudy\\Arg::CaPtOr();', false, false, false];
        yield 'mixed case rest' => ['$x->go(\\' . \Rasuvaeff\Understudy\Arg::class . '::ReSt());', false, false, true];
        yield 'captor factory' => ['\\Rasuvaeff\\Understudy\\Arg::captor();', false, false, false];
        yield 'foreign matcher' => ['Other\\Arg::int();', false, false, false];
        yield 'dynamic matcher' => ['\\Rasuvaeff\\Understudy\\Arg::$method();', false, false, false];
        yield 'first class callable' => ['\\Rasuvaeff\\Understudy\\when(...);', false, false, false];
        yield 'method rest' => ['$x->go(1, \\' . \Rasuvaeff\Understudy\Arg::class . '::rest());', false, false, true];
        yield 'nullsafe rest' => ['$x?->go(\\' . \Rasuvaeff\Understudy\Arg::class . '::rest());', false, false, true];
        yield 'static rest' => ['Other::go(\\Rasuvaeff\\Understudy\\Arg::rest());', false, false, true];
        yield 'function rest' => ['go(\\' . \Rasuvaeff\Understudy\Arg::class . '::rest());', false, false, true];
        yield 'not last' => ['$x->go(\\' . \Rasuvaeff\Understudy\Arg::class . '::rest(), 1);', false, false, false];
        yield 'foreign rest' => ['$x->go(Other\\Arg::rest());', false, false, false];
        yield 'rest dynamic class' => ['$x->go($class::rest());', false, false, false];
        yield 'rest dynamic name' => ['$x->go(\\' . \Rasuvaeff\Understudy\Arg::class . '::$method());', false, false, false];
        yield 'different matcher last' => ['$x->go(\\' . \Rasuvaeff\Understudy\Arg::class . '::any());', false, false, false];
    }

    public function resetDropsAllThreeIndexes(): void
    {
        foreach ([SpecificationScope::index(), SpecificationScope::restCalls(), SpecificationScope::matcherCalls()] as $index) {
            $index->record('file.php', 1, 3);
        }
        SpecificationScope::reset();

        Assert::false(SpecificationScope::index()->covers('file.php', 2));
        Assert::false(SpecificationScope::restCalls()->covers('file.php', 2));
        Assert::false(SpecificationScope::matcherCalls()->covers('file.php', 2));
    }
    public function aNonStringResolvedNameFallsBackToTheWrittenName(): void
    {
        $env = new HookEnvironment('\\Rasuvaeff\\Understudy\\Arg::int();');
        $env->expression->class->setAttribute('resolvedName', 7);
        SpecificationScope::beforeExpressionAnalysis($env->before());

        Assert::true(SpecificationScope::matcherCalls()->covers($env->source->getFilePath(), $env->expression->getStartFilePos()));
    }

}
