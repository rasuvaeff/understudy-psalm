<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests;

use Rasuvaeff\Understudy\Captor;
use Rasuvaeff\Understudy\Psalm\CaptorRecorder;
use Rasuvaeff\Understudy\Psalm\SpecificationScope;
use Rasuvaeff\Understudy\Psalm\Tests\Support\HookEnvironment;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(CaptorRecorder::class)]
final class CaptorRecorderTest
{
    public function registersOnlyForTheRealCaptor(): void
    {
        Assert::same(CaptorRecorder::getClassLikeNames(), [Captor::class]);
    }

    public function captureRecordsItsExactFileRangeAndLeavesTheTypeAlone(): void
    {
        $env = new HookEnvironment('$captor->capture();');
        $start = $env->expression->getStartFilePos();
        $end = $env->expression->getEndFilePos();
        $file = $env->source->getFilePath();

        Assert::null(CaptorRecorder::getMethodReturnType($env->method('capture')));
        Assert::true(SpecificationScope::matcherCalls()->covers($file, $start));
        Assert::true(SpecificationScope::matcherCalls()->covers($file, $end));
        Assert::false(SpecificationScope::matcherCalls()->covers($file, $start - 1));
        Assert::false(SpecificationScope::matcherCalls()->covers($file, $end + 1));
        Assert::false(SpecificationScope::matcherCalls()->covers('other.php', $start));
        Assert::false(SpecificationScope::index()->covers($file, $start));
    }

    public function otherCaptorMethodsDoNotCreateMatchers(): void
    {
        $env = new HookEnvironment('$captor->values();');

        Assert::null(CaptorRecorder::getMethodReturnType($env->method('values')));
        Assert::false(SpecificationScope::matcherCalls()->covers($env->source->getFilePath(), $env->expression->getStartFilePos()));
    }
}
