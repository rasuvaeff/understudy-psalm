<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests;

use Psalm\Issue\ArgumentTypeCoercion;
use Psalm\Issue\InvalidArgument;
use Psalm\Issue\InvalidScalarArgument;
use Psalm\Issue\MixedArgument;
use Psalm\Issue\MixedArgumentTypeCoercion;
use Psalm\Issue\PossiblyInvalidArgument;
use Psalm\Issue\PossiblyNullArgument;
use Psalm\Issue\TooFewArguments;
use Psalm\Issue\UndefinedMethod;
use Psalm\Plugin\EventHandler\Event\BeforeAddIssueEvent;
use Rasuvaeff\Understudy\Psalm\MatcherArgument;
use Rasuvaeff\Understudy\Psalm\SpecificationScope;
use Rasuvaeff\Understudy\Psalm\Tests\Support\HookEnvironment;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(MatcherArgument::class)]
final class MatcherArgumentTest
{
    #[DataProvider('issues')]
    public function suppressionNeedsBothTheSpecificationAndTheRightCall(string $class, bool $argument, bool $rest): void
    {
        $env = new HookEnvironment('$double->method();');
        $event = new BeforeAddIssueEvent(new $class('Problem', $env->location(), 'Fixture::method'), fixable: false, codebase: $env->codebase);
        $file = $env->source->getFilePath();
        $start = $env->expression->getStartFilePos();
        $end = $env->expression->getEndFilePos();

        Assert::null(MatcherArgument::beforeAddIssue($event));
        SpecificationScope::index()->record($file, $start, $end);
        Assert::null(MatcherArgument::beforeAddIssue($event));
        SpecificationScope::matcherCalls()->record($file, $start, $end);
        Assert::same(MatcherArgument::beforeAddIssue($event), $argument ? false : null);
        SpecificationScope::restCalls()->record($file, $start, $end);
        Assert::same(MatcherArgument::beforeAddIssue($event), $argument || $rest ? false : null);
        SpecificationScope::index()->forget();
        Assert::null(MatcherArgument::beforeAddIssue($event));
    }

    public static function issues(): iterable
    {
        yield 'invalid' => [InvalidArgument::class, true, false];
        yield 'mixed' => [MixedArgument::class, true, false];
        yield 'mixed coercion' => [MixedArgumentTypeCoercion::class, true, false];
        yield 'possibly invalid' => [PossiblyInvalidArgument::class, true, false];
        yield 'possibly null' => [PossiblyNullArgument::class, true, false];
        yield 'coercion' => [ArgumentTypeCoercion::class, true, false];
        yield 'scalar' => [InvalidScalarArgument::class, true, false];
        yield 'arity' => [TooFewArguments::class, false, true];
        yield 'undefined method' => [UndefinedMethod::class, false, false];
    }
}
