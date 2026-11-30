<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests\Integration;

use Rasuvaeff\Understudy\Psalm\Tests\Support\MatcherReports;
use Testo\Codecov\CoversNothing;
use Testo\Test;

/**
 * The feasibility gate the plan puts before every other rule of this plugin
 * (§7): a matcher must stop being an error where it belongs, and must stay an
 * error where it does not.
 *
 * Driven as a real Psalm process over a fixture project, because a plugin
 * that loads and does nothing passes a positive fixture exactly as well as
 * one that works. The control run — the same files, the same config, no
 * plugin — is what tells those two apart.
 *
 * @internal
 */
#[Test]
#[CoversNothing]
final class MatcherSuppressionIntegrationTest
{
    use MatcherReports;

    /**
     * @return list<array{file_name: string, type: string, severity: string, message: string, line_from: int}>
     */
    private function runPsalm(string $config, string $fixture = 'Matchers', bool $showInfo = false): array
    {
        $root = dirname(__DIR__, 2);
        $project = __DIR__ . '/Fixtures/' . $fixture;

        $command = sprintf(
            '%s %s --config=%s --root=%s --output-format=json --no-progress --no-cache%s 2>/dev/null',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($root . '/vendor/bin/psalm'),
            escapeshellarg($project . '/' . $config),
            escapeshellarg($project),
            $showInfo ? ' --show-info=true' : '',
        );

        exec($command, $lines);

        /** @var list<array{file_name: string, type: string, severity: string, message: string, line_from: int}> $report */
        $report = json_decode(implode("\n", $lines), associative: true) ?? [];

        return $report;
    }

}
