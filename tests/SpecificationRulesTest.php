<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests;

use PhpParser\Node\Expr\MethodCall;
use PhpParser\NodeFinder;
use Psalm\IssueBuffer;
use Psalm\Type;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;
use Rasuvaeff\Understudy\Captor;
use Rasuvaeff\Understudy\Psalm\SpecificationRules;
use Rasuvaeff\Understudy\Psalm\Tests\Support\HookEnvironment;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(SpecificationRules::class)]
final class SpecificationRulesTest
{
    private const string CONTRACTS = <<<'CODE'
        namespace RuleTypes;
        class Book {}
        class Pen {}
        interface Contract {
            public function number(int $value): bool;
            public function book(Book $value): bool;
            public function untyped($value): bool;
            public function mixedParameters($one, int $two): bool;
            public function two(int $one, int $two): bool;
        }
        CODE;

    #[DataProvider('uncertainCalls')]
    public function uncertainSpecificationsRemainSilent(string $code): void
    {
        $env = new HookEnvironment($code);
        $env->scan(self::CONTRACTS);

        Assert::null(SpecificationRules::afterExpressionAnalysis($env->after()));
        Assert::same(IssueBuffer::getIssuesData(), []);
    }

    public static function uncertainCalls(): iterable
    {
        yield 'verify without a closure' => ['\\Rasuvaeff\\Understudy\\verify($callback, times: 3, never: true);'];
        yield 'no closure' => ['\\Rasuvaeff\\Understudy\\when($unknown);'];
        yield 'unknown receiver' => ['\\Rasuvaeff\\Understudy\\when(fn() => $unknown->number(\\Rasuvaeff\\Understudy\\Arg::string()));'];
        yield 'nullsafe receiver' => ['\\Rasuvaeff\\Understudy\\when(fn() => $unknown?->number(\\Rasuvaeff\\Understudy\\Arg::string()));'];
        yield 'dynamic method' => ['\\Rasuvaeff\\Understudy\\when(fn() => $unknown->$method());'];
        yield 'foreign function' => ['Other\\when(fn() => 1);'];
        yield 'dynamic function' => ['$verb(fn() => $unknown->number());'];
        yield 'dynamic class' => ['$class::when(fn() => $unknown->number());'];
        yield 'dynamic static method' => ['\\Rasuvaeff\\Understudy\\Understudy::$method(fn() => $unknown->number());'];
        yield 'unrelated fluent times' => ['$other->times(5, 2);'];
        yield 'unrelated chained times' => ['$other->returns(1)->times(5, 2);'];
        yield 'dynamic fluent method' => ['$other->$method(5, 2);'];
        yield 'first class callable' => ['\\Rasuvaeff\\Understudy\\when(...);'];
    }

    #[DataProvider('matcherCases')]
    public function reportsOnlyKnownIncompatibleMatchers(string $method, string $argument, ?string $expected): void
    {
        $env = new HookEnvironment('\\Rasuvaeff\\Understudy\\when(fn() => $double->' . $method . '(' . $argument . '));');
        $env->scan(self::CONTRACTS);
        foreach ((new NodeFinder())->findInstanceOf([$env->expression], MethodCall::class) as $call) {
            $env->types->setType($call->var, new Union([new TNamedObject('RuleTypes\\Contract')]));
        }
        SpecificationRules::afterExpressionAnalysis($env->after());
        $issues = array_merge([], ...array_values(IssueBuffer::getIssuesData()));
        Assert::same(count($issues), $expected === null ? 0 : 1);
        if ($expected !== null) {
            Assert::same($issues[0]->type, 'UnderstudyMisuse');
            Assert::same($issues[0]->message, $expected);
        }
    }

    public static function matcherCases(): iterable
    {
        $wrong = 'This understudy specification cannot work: `Arg::string()` matches a value of type string, and this parameter accepts int. No argument can satisfy both, so the specification can never match.';
        yield 'wrong scalar matcher' => ['number', '\\Rasuvaeff\\Understudy\\Arg::string()', $wrong];
        yield 'right scalar matcher' => ['number', '\\Rasuvaeff\\Understudy\\Arg::int()', null];
        yield 'extra argument without parameter type' => ['number', '1, \\Rasuvaeff\\Understudy\\Arg::string()', null];
        yield 'untyped before typed parameter' => ['mixedParameters', '1, \\Rasuvaeff\\Understudy\\Arg::string()', $wrong];
        yield 'untyped parameter' => ['untyped', '\\Rasuvaeff\\Understudy\\Arg::string()', null];
        yield 'unknown method' => ['unknown', '\\Rasuvaeff\\Understudy\\Arg::string()', null];
        yield 'ordinary value' => ['number', '1', null];
        yield 'foreign matcher' => ['number', 'Other\\Arg::string()', null];
        yield 'dynamic matcher name' => ['number', '\\Rasuvaeff\\Understudy\\Arg::$method()', null];
        yield 'dynamic matcher class' => ['number', '$class::string()', null];
        yield 'instance matcher without class' => ['book', '\\Rasuvaeff\\Understudy\\Arg::instanceOf()', null];
        yield 'instance matcher dynamic class' => ['book', '\\Rasuvaeff\\Understudy\\Arg::instanceOf($class)', null];
        yield 'instance matcher non-class constant' => ['book', '\\Rasuvaeff\\Understudy\\Arg::instanceOf(RuleTypes\\Pen::NAME)', null];
        yield 'instance matcher self' => ['book', '\\Rasuvaeff\\Understudy\\Arg::instanceOf(self::class)', null];
        yield 'instance matcher static' => ['book', '\\Rasuvaeff\\Understudy\\Arg::instanceOf(static::class)', null];
        yield 'instance matcher parent' => ['book', '\\Rasuvaeff\\Understudy\\Arg::instanceOf(parent::class)', null];
        yield 'known unrelated class' => ['book', '\\Rasuvaeff\\Understudy\\Arg::instanceOf(RuleTypes\\Pen::class)', 'This understudy specification cannot work: `Arg::instanceOf()` matches a value of type RuleTypes\\Pen, and this parameter accepts RuleTypes\\Book. No argument can satisfy both, so the specification can never match.'];
        yield 'instance matcher unknown' => ['book', '\\Rasuvaeff\\Understudy\\Arg::instanceOf(Unknown::class)', null];
    }

    #[DataProvider('captorTypes')]
    public function captorClassMustBeAnUnambiguousNamedObject(?Union $receiver, string $call, bool $reported): void
    {
        $env = new HookEnvironment('\\Rasuvaeff\\Understudy\\when(fn() => $double->book(' . $call . '));');
        $env->scan(self::CONTRACTS);
        foreach ((new NodeFinder())->findInstanceOf([$env->expression], MethodCall::class) as $method) {
            if ($method->var instanceof \PhpParser\Node\Expr\Variable && $method->var->name === 'double') {
                $env->types->setType($method->var, new Union([new TNamedObject('RuleTypes\\Contract')]));
            } elseif ($receiver instanceof \Psalm\Type\Union) {
                $env->types->setType($method->var, $receiver);
            }
        }
        SpecificationRules::afterExpressionAnalysis($env->after());
        $issues = array_merge([], ...array_values(IssueBuffer::getIssuesData()));

        Assert::same(count($issues), $reported ? 1 : 0);
        if ($reported) {
            Assert::same($issues[0]->message, 'This understudy specification cannot work: `capture()` matches a value of type RuleTypes\\Pen, and this parameter accepts RuleTypes\\Book. No argument can satisfy both, so the specification can never match.');
        }
    }

    #[DataProvider('captorTypes')]
    public function capturedClassExtractionRejectsAmbiguousAndForeignCalls(?Union $receiver, string $call, bool $known): void
    {
        $expression = \Rasuvaeff\Understudy\Psalm\Tests\Support\Parse::expression($call . ';');
        $types = new \Psalm\Internal\Provider\NodeDataProvider();
        if ($receiver instanceof \Psalm\Type\Union && $expression instanceof MethodCall) {
            $types->setType($expression->var, $receiver);
        }
        $method = new \ReflectionMethod(SpecificationRules::class, 'capturedClass');

        Assert::same($method->invoke(null, $expression, $types), $known ? 'RuleTypes\\Pen' : null);
    }

    public static function captorTypes(): iterable
    {
        $pen = new Union([new TNamedObject('RuleTypes\\Pen')]);
        $captor = new Union([new TGenericObject(Captor::class, [$pen])]);
        yield 'known wrong class' => [$captor, '$captor->capture()', true];
        yield 'unknown receiver' => [null, '$captor->capture()', false];
        yield 'receiver union' => [new Union([new TGenericObject(Captor::class, [$pen]), new TNamedObject('Other')]), '$captor->capture()', false];
        yield 'non-generic object' => [new Union([new TNamedObject(Captor::class)]), '$captor->capture()', false];
        yield 'foreign generic' => [new Union([new TGenericObject('Other', [$pen])]), '$captor->capture()', false];
        yield 'unknown held type' => [new Union([new TGenericObject(Captor::class, [Type::getMixed()])]), '$captor->capture()', false];
        yield 'held union' => [new Union([new TGenericObject(Captor::class, [new Union([new TNamedObject('RuleTypes\\Pen'), new TNamedObject('RuleTypes\\Book')])])]), '$captor->capture()', false];
        yield 'held intersection' => [new Union([new TGenericObject(Captor::class, [new Union([new TNamedObject('RuleTypes\\Pen', extra_types: ['extra' => new TNamedObject('Other')])])])]), '$captor->capture()', false];
        yield 'case insensitive captor' => [new Union([new TGenericObject(strtolower(Captor::class), [$pen])]), '$captor->capture()', true];
        yield 'held literals are not classes' => [new Union([new TGenericObject(Captor::class, [new Union([new \Psalm\Type\Atomic\TLiteralString('one'), new \Psalm\Type\Atomic\TLiteralString('two')])])]), '$captor->capture()', false];
        yield 'empty held class' => [new Union([new TGenericObject(Captor::class, [new Union([new TNamedObject('')])])]), '$captor->capture()', false];
    }
    #[DataProvider('cardinalities')]
    public function fluentAndStaticCardinalityFormsKeepTheSameDiagnostic(string $code, bool $reported): void
    {
        $env = new HookEnvironment($code);
        SpecificationRules::afterExpressionAnalysis($env->after());
        $issues = array_merge([], ...array_values(IssueBuffer::getIssuesData()));

        Assert::same(count($issues), $reported ? 1 : 0);
        if ($reported) {
            Assert::same($issues[0]->message, 'This understudy specification cannot work: no run satisfies at least 5 calls and at most 2. Did the bounds get swapped?');
        }
    }

    public static function cardinalities(): iterable
    {
        yield 'named fluent' => ['\\Rasuvaeff\\Understudy\\expect(fn() => $x->go())->times(maximum: 2, minimum: 5);', true];
        yield 'named fluent reversed' => ['\\Rasuvaeff\\Understudy\\expect(fn() => $x->go())->times(minimum: 5, maximum: 2);', true];
        yield 'case insensitive method' => ['\\Rasuvaeff\\Understudy\\expect(fn() => $x->go())->TIMES(5, 2);', true];
        yield 'static verify' => ['\\Rasuvaeff\\Understudy\\Understudy::verify(fn() => $x->go(), minimum: 5, maximum: 2);', true];
        yield 'unrelated fluent method' => ['\\Rasuvaeff\\Understudy\\expect(fn() => $x->go())->other(5, 2);', false];
        yield 'unknown argument name' => ['\\Rasuvaeff\\Understudy\\expect(fn() => $x->go())->times(other: 5);', false];
        yield 'extra positional argument' => ['\\Rasuvaeff\\Understudy\\expect(fn() => $x->go())->times(1, 2, 3);', false];
        yield 'dynamic bound' => ['\\Rasuvaeff\\Understudy\\expect(fn() => $x->go())->times($minimum, 2);', false];
        yield 'single bound' => ['\\Rasuvaeff\\Understudy\\expect(fn() => $x->go())->times(1);', false];
    }

    #[DataProvider('restParameters')]
    public function restSuggestionsRespectTheRealRequiredAndVariadicParameters(string $declaration, bool $suggested): void
    {
        $env = new HookEnvironment('\\Rasuvaeff\\Understudy\\when(fn() => $double->call(\\Rasuvaeff\\Understudy\\Arg::any(), \\Rasuvaeff\\Understudy\\Arg::any(), \\Rasuvaeff\\Understudy\\Arg::any()));');
        $env->scan('namespace RestTypes; interface Contract { public function call(' . $declaration . '): bool; }');
        $call = (new NodeFinder())->findFirstInstanceOf([$env->expression], MethodCall::class);
        $env->types->setType($call->var, new Union([new TNamedObject('RestTypes\\Contract')]));
        SpecificationRules::afterExpressionAnalysis($env->after());
        $issues = array_merge([], ...array_values(IssueBuffer::getIssuesData()));

        Assert::same(count($issues), $suggested ? 1 : 0);
        if ($suggested) {
            Assert::same($issues[0]->type, 'UnderstudyRestSuggestion');
            Assert::same($issues[0]->message, 'The last 3 arguments are all `Arg::any()` and can be one `Arg::rest()`. The method has no variadic parameter, so `rest()` matches exactly the same calls and says outright that the arguments from here on do not matter.');
        }
    }

    public static function restParameters(): iterable
    {
        yield 'all supplied' => ['int $a, int $b, int $c', true];
        yield 'missing required argument' => ['int $a, int $b, int $c, int $d', false];
        yield 'optional arguments can be omitted' => ['int $a, int $b = 0, int $c = 0, int $d = 0, int $e = 0', true];
        yield 'variadic tail keeps its length' => ['int $a, int $b, int ...$rest', false];
        yield 'optional parameters do not reduce required count' => ['int $a, int $b, int $c, int $d, int $e = 0, int $f = 0, int $g = 0', false];
    }

    public function aDifferentMethodOrAnArgumentIsNotACaptureEvenOnARealCaptor(): void
    {
        $types = new \Psalm\Internal\Provider\NodeDataProvider();
        $captor = new Union([new TGenericObject(Captor::class, [new Union([new TNamedObject('RuleTypes\\Pen')])])]);
        $method = new \ReflectionMethod(SpecificationRules::class, 'capturedClass');
        foreach (['$captor->values();', '$captor->$name();', '$captor->capture(1);'] as $code) {
            $expression = \Rasuvaeff\Understudy\Psalm\Tests\Support\Parse::expression($code);
            $types->setType($expression->var, $captor);
            Assert::null($method->invoke(null, $expression, $types));
        }
        Assert::null($method->invoke(null, new \PhpParser\Node\Expr\Variable('captor'), $types));
    }

    public function literalClassesIgnoreDynamicAndSpecialNamesAndUseOnlyStringMetadata(): void
    {
        $method = new \ReflectionMethod(SpecificationRules::class, 'literalClass');
        foreach (['$value;', '$class::class;', 'self::class;', 'parent::class;', 'static::class;', 'Named::OTHER;'] as $code) {
            Assert::null($method->invoke(null, \Rasuvaeff\Understudy\Psalm\Tests\Support\Parse::expression($code)));
        }
        Assert::null($method->invoke(null, null));
        $literal = \Rasuvaeff\Understudy\Psalm\Tests\Support\Parse::expression('Named::class;');
        $literal->class->setAttribute('resolvedName', 7);
        Assert::same($method->invoke(null, $literal), 'Named');
        $literal->class->setAttribute('resolvedName', '\\Resolved');
        Assert::same($method->invoke(null, $literal), 'Resolved');
        $literal->class->setAttribute('resolvedName', '');
        Assert::null($method->invoke(null, $literal));
    }

    public function sparseParserArgumentArraysAreNormalizedBeforeParameterLookup(): void
    {
        $env = new HookEnvironment('\\Rasuvaeff\\Understudy\\when(fn() => $double->number(\\Rasuvaeff\\Understudy\\Arg::string()));');
        $env->scan(self::CONTRACTS);
        $call = (new NodeFinder())->findFirstInstanceOf([$env->expression], MethodCall::class);
        $call->args = [10 => $call->args[0]];
        $env->types->setType($call->var, new Union([new TNamedObject('RuleTypes\\Contract')]));
        SpecificationRules::afterExpressionAnalysis($env->after());
        $issues = array_merge([], ...array_values(IssueBuffer::getIssuesData()));

        Assert::same(count($issues), 1);
        Assert::same($issues[0]->type, 'UnderstudyMisuse');
    }

    public function sparseParserArgumentArraysAreNormalizedBeforeReadingARestTail(): void
    {
        $env = new HookEnvironment('\\Rasuvaeff\\Understudy\\when(fn() => $double->call(\\Rasuvaeff\\Understudy\\Arg::any(), \\Rasuvaeff\\Understudy\\Arg::any(), \\Rasuvaeff\\Understudy\\Arg::any()));');
        $env->scan('namespace RestTypes; interface Contract { public function call(int $one, int $two, int $three): bool; }');
        $call = (new NodeFinder())->findFirstInstanceOf([$env->expression], MethodCall::class);
        $call->args = array_combine([10, 20, 30], $call->args);
        $env->types->setType($call->var, new Union([new TNamedObject('RestTypes\\Contract')]));
        SpecificationRules::afterExpressionAnalysis($env->after());
        $issues = array_merge([], ...array_values(IssueBuffer::getIssuesData()));

        Assert::same(count($issues), 1);
        Assert::same($issues[0]->type, 'UnderstudyRestSuggestion');
    }

}
