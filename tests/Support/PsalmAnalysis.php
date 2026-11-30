<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests\Support;

use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use Psalm\Config;
use Psalm\Internal\Analyzer\ProjectAnalyzer;
use Psalm\Internal\IncludeCollector;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\Internal\Provider\FileProvider;
use Psalm\Internal\Provider\FileStorageProvider;
use Psalm\Internal\Provider\Providers;
use Psalm\IssueBuffer;
use Rasuvaeff\Understudy\Psalm\SpecificationScope;

/**
 * Psalm's real backend is test infrastructure only: production hooks keep
 * using its public events. Each configuration gets isolated storage and
 * issue buffers; repeated assertions reuse the completed diagnostic report.
 *
 * @internal
 */
final class PsalmAnalysis
{
    /** @var array<string, list<array{file_name: string, type: string, severity: string, message: string, line_from: int}>> */
    private static array $reports = [];

    /**
     * @return list<array{file_name: string, type: string, severity: string, message: string, line_from: int}>
     */
    public static function report(string $configFile, string $fixture, bool $showInfo): array
    {
        $key = $fixture . '/' . $configFile;
        if (!isset(self::$reports[$key])) {
            if (!defined('PSALM_VERSION')) {
                define('PSALM_VERSION', InstalledVersions::getPrettyVersion('vimeo/psalm'));
            }
            if (!defined('PHP_PARSER_VERSION')) {
                define('PHP_PARSER_VERSION', InstalledVersions::getPrettyVersion('nikic/php-parser'));
            }

            IssueBuffer::clearCache();
            ClassLikeStorageProvider::deleteAll();
            FileStorageProvider::deleteAll();
            SpecificationScope::reset();

            $root = dirname(__DIR__, 2);
            $project = $root . '/tests/Integration/Fixtures/' . $fixture;
            $config = Config::loadFromXMLFile($project . '/' . $configFile, $project);
            $config->setIncludeCollector(new IncludeCollector());
            $loaders = array_values(ClassLoader::getRegisteredLoaders());
            $parameter = (new \ReflectionMethod(Config::class, 'setComposerClassLoader'))->getParameters()[0];
            $type = $parameter->getType();
            $config->setComposerClassLoader($type instanceof \ReflectionNamedType && $type->getName() === 'array' ? $loaders : $loaders[0]);
            $analyzer = new ProjectAnalyzer($config, new Providers(new FileProvider()));
            $analyzer->check($project);

            $report = [];
            foreach (IssueBuffer::getIssuesData() as $issues) {
                foreach ($issues as $issue) {
                    $report[] = [
                        'file_name' => $issue->file_name,
                        'type' => $issue->type,
                        'severity' => $issue->severity,
                        'message' => $issue->message,
                        'line_from' => $issue->line_from,
                    ];
                }
            }
            usort($report, static fn(array $a, array $b): int => strcmp($a['file_name'], $b['file_name']) ?: ($a['line_from'] <=> $b['line_from']));
            self::$reports[$key] = $report;
        }

        return array_values(array_filter(self::$reports[$key], static fn(array $issue): bool => $showInfo || $issue['severity'] === 'error'));
    }
}
