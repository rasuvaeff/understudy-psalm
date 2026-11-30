<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests;

use Rasuvaeff\Understudy\Psalm\BuilderReturnType;
use Rasuvaeff\Understudy\Psalm\Internal\BuilderType;
use Rasuvaeff\Understudy\Psalm\SpecificationRules;
use Rasuvaeff\Understudy\Psalm\StaticBuilderReturnType;
use Rasuvaeff\Understudy\Psalm\Tests\Support\MatcherReports;
use Rasuvaeff\Understudy\Psalm\Tests\Support\PsalmAnalysis;
use Testo\Codecov\Covers;
use Testo\Test;

/**
 * Real Psalm analysis inside the coverage process. The CLI suite remains the
 * consumer control; these assertions also make the hook mutants observable.
 *
 * @internal
 */
#[Test]
#[Covers(SpecificationRules::class)]
#[Covers(BuilderReturnType::class)]
#[Covers(StaticBuilderReturnType::class)]
#[Covers(BuilderType::class)]
final class HookAnalysisTest
{
    use MatcherReports {
        withoutThePluginBothFilesAreReported as private;
        firstClassCallableSyntaxDoesNotCrashTheRun as private;
        withThePluginOnlyTheLeakIsReported as private;
        suppressionBoundariesAreLocatedByCall as private;
        anArmedProtocolIsASpecificationScopeLikeAnyOther as private;
        everyMisuseIsReportedAndNothingElseIs as private;
        aRefinedParameterTypeIsStillItsOwnKind as private;
        anAnswerOfTheWrongShapeIsReported as private;
        aMatcherOfTheWrongShapeIsReported as private;
        aDoubleIsReadThroughAFieldAndAsBothItsContracts as private;
        aTailOfAnyIsSuggestedAsRest as private;
        theSuggestionLevelIsTheProjectsToChoose as private;
        theWireShapeIsReadFromTheConstructor as private;
        theWireShapeAgreesWithTheCoreOnUnionsAndIntersections as private;
        theWireShapeOmitsKeysTheCoreDoesNotDouble as private;
        aNamesakeIsNotClaimedAndAnAliasIsStillOurs as private;
        aForeignCaptureKeepsItsDiagnostic as private;
        theSuppressionHookJudgesByResolutionToo as private;
    }

    public function allDiagnosticContractsRunUnderCoverage(): void
    {
        $this->withoutThePluginBothFilesAreReported();
        $this->firstClassCallableSyntaxDoesNotCrashTheRun();
        $this->withThePluginOnlyTheLeakIsReported();
        $this->suppressionBoundariesAreLocatedByCall();
        $this->anArmedProtocolIsASpecificationScopeLikeAnyOther();
        $this->everyMisuseIsReportedAndNothingElseIs();
        $this->aRefinedParameterTypeIsStillItsOwnKind();
        $this->anAnswerOfTheWrongShapeIsReported();
        $this->aMatcherOfTheWrongShapeIsReported();
        $this->aDoubleIsReadThroughAFieldAndAsBothItsContracts();
        $this->aTailOfAnyIsSuggestedAsRest();
        $this->theSuggestionLevelIsTheProjectsToChoose();
        $this->theWireShapeIsReadFromTheConstructor();
        $this->theWireShapeAgreesWithTheCoreOnUnionsAndIntersections();
        $this->theWireShapeOmitsKeysTheCoreDoesNotDouble();
        $this->aNamesakeIsNotClaimedAndAnAliasIsStillOurs();
        $this->aForeignCaptureKeepsItsDiagnostic();
        $this->theSuppressionHookJudgesByResolutionToo();
    }

    /**
     * @return list<array{file_name: string, type: string, severity: string, message: string, line_from: int}>
     */
    private function runPsalm(string $config, string $fixture = 'Matchers', bool $showInfo = false): array
    {
        return PsalmAnalysis::report($config, $fixture, $showInfo);
    }
}
