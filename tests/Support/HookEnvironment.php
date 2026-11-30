<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests\Support;

use Composer\InstalledVersions;
use PhpParser\Node\Expr;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Config;
use Psalm\Context;
use Psalm\Internal\Analyzer\FileAnalyzer;
use Psalm\Internal\Analyzer\ProjectAnalyzer;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\Provider\FileProvider;
use Psalm\Internal\Provider\NodeDataProvider;
use Psalm\Internal\Provider\Providers;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\BeforeExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Rasuvaeff\Understudy\Psalm\SpecificationScope;

/**
 * Real Psalm events and node storage for focused hook boundary tests.
 * Backend internals are confined to test infrastructure, never plugin code.
 *
 * @internal
 */
final readonly class HookEnvironment
{
    public Codebase $codebase;
    public Context $context;
    public StatementsAnalyzer $source;
    public NodeDataProvider $types;
    public Expr $expression;

    public function __construct(string $code)
    {
        if (!defined('PSALM_VERSION')) {
            define('PSALM_VERSION', InstalledVersions::getPrettyVersion('vimeo/psalm'));
        }
        if (!defined('PHP_PARSER_VERSION')) {
            define('PHP_PARSER_VERSION', InstalledVersions::getPrettyVersion('nikic/php-parser'));
        }
        IssueBuffer::clearCache();
        \Psalm\Internal\Provider\ClassLikeStorageProvider::deleteAll();
        \Psalm\Internal\Provider\FileStorageProvider::deleteAll();
        SpecificationScope::reset();
        $root = dirname(__DIR__, 2);
        $config = Config::loadFromXML($root, '<psalm errorLevel="1"><projectFiles><directory name="src"/><directory name="build"/></projectFiles></psalm>');
        $files = new FileProvider();
        $project = new ProjectAnalyzer($config, new Providers($files));
        $path = $root . '/build/hook-input.php';
        $files->addTemporaryFileChanges($path, "<?php\n" . $code);
        $this->codebase = $project->getCodebase();
        $this->codebase->analyzer->addFilesToShowResults([$path => $path]);
        $this->context = new Context();
        $this->types = new NodeDataProvider();
        $file = new FileAnalyzer($project, $path, 'hook-input.php');
        $constructor = new \ReflectionMethod(StatementsAnalyzer::class, '__construct');
        $this->source = $constructor->getNumberOfRequiredParameters() > 2
            ? new StatementsAnalyzer($file, $this->types, root_scope: false)
            : new StatementsAnalyzer($file, $this->types);
        $this->expression = Parse::expression($code);
    }

    public function scan(string $code): void
    {
        $path = dirname(__DIR__, 2) . '/build/hook-contracts-' . bin2hex(random_bytes(6)) . '.php';

        try {
            $this->codebase->file_provider->setContents($path, "<?php\n" . $code);
            $this->codebase->addFilesToAnalyze([$path => $path]);
            $this->codebase->scanFiles();
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function before(): BeforeExpressionAnalysisEvent
    {
        return new BeforeExpressionAnalysisEvent($this->expression, $this->context, $this->source, $this->codebase);
    }

    public function after(): AfterExpressionAnalysisEvent
    {
        return new AfterExpressionAnalysisEvent($this->expression, $this->context, $this->source, $this->codebase);
    }

    public function method(string $name): MethodReturnTypeProviderEvent
    {
        if (!$this->expression instanceof \PhpParser\Node\Expr\MethodCall && !$this->expression instanceof \PhpParser\Node\Expr\StaticCall) {
            throw new \LogicException('A method event needs a method call');
        }

        return new MethodReturnTypeProviderEvent($this->source, 'Fixture', $name, $this->expression, $this->context, $this->location());
    }

    public function location(): CodeLocation
    {
        return new CodeLocation($this->source, $this->expression);
    }
}
