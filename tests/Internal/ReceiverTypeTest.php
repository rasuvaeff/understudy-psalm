<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests\Internal;

use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use Psalm\Context;
use Psalm\Internal\Provider\NodeDataProvider;
use Psalm\Type;
use Psalm\Type\Atomic\TInt;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Union;
use Rasuvaeff\Understudy\Psalm\Internal\ReceiverType;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(ReceiverType::class)]
final class ReceiverTypeTest
{
    public function aNodeTypeWinsOverTheVariableFallback(): void
    {
        $node = new Variable('receiver');
        $types = new NodeDataProvider();
        $types->setType($node, new Union([new TNamedObject('NodeType')]));
        $context = new Context();
        $context->vars_in_scope['$receiver'] = new Union([new TNamedObject('Fallback')]);

        Assert::same(ReceiverType::classesOf($node, $types, $context), ['NodeType']);
    }

    public function aPlainVariableCanUseItsContextType(): void
    {
        $context = new Context();
        $context->vars_in_scope['$receiver'] = new Union([new TNamedObject('Fallback')]);

        Assert::same(ReceiverType::classesOf(new Variable('receiver'), new NodeDataProvider(), $context), ['Fallback']);
        Assert::same(ReceiverType::classesOf(new Variable('unknown'), new NodeDataProvider(), $context), []);
        Assert::same(ReceiverType::classesOf(new Variable(new Variable('dynamic')), new NodeDataProvider(), $context), []);
        Assert::same(ReceiverType::classesOf(new PropertyFetch(new Variable('this'), 'receiver'), new NodeDataProvider(), $context), []);
    }

    public function unionsAndIntersectionsKeepEveryNamedClassInOrder(): void
    {
        $node = new Variable('receiver');
        $types = new NodeDataProvider();
        $types->setType($node, new Union([
            new TInt(),
            new TNamedObject('Primary', extra_types: [
                'other' => new TNamedObject('Other'),
                'template' => new TTemplateParam('T', Type::getMixed(), 'Fixture'),
            ]),
            new TNamedObject('Second'),
        ]));

        Assert::same(ReceiverType::classesOf($node, $types, new Context()), ['Primary', 'Other', 'Second']);
    }
}
