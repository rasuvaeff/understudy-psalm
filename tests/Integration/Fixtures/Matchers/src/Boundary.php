<?php

declare(strict_types=1);

namespace Fixture\Matchers;

use Rasuvaeff\Understudy\Arg;
use Rasuvaeff\Understudy\Understudy;

use function Rasuvaeff\Understudy\when;

/**
 * Calls that deliberately sit next to a specification. The plugin must use
 * the call's offsets, not a shared source line, when deciding what to hide.
 */
final class Boundary
{
    public function captorFactoryIsNotAMatcher(): void
    {
        $gate = Understudy::for(Gate::class);

        when(static fn(): bool => $gate->open(Arg::captor()));
    }

    public function aRealRestCallOnTheSameLineKeepsItsArityIssue(): void
    {
        $gate = Understudy::for(Gate::class);

        // The specification's call passes a valid `2` into `int $outcome`
        // before its `Arg::rest()`, so its report shape is one per-parameter
        // arity issue and one mixed-argument issue — against the real call's
        // two and one. Same source line, distinguishable shapes: the counts
        // below can tell WHICH call's diagnostics survived, and suppressing
        // the real call instead of the specification fails them.
        [when(static fn() => $gate->record('svc', 2, Arg::rest())), $gate->record('svc', Arg::rest())];
    }
}
