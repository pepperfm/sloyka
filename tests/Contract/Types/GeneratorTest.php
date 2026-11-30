<?php

declare(strict_types=1);

namespace Framework\Tests\Contract\Types;

use Example\Tasks\TaskApplication;
use Example\Tasks\TaskController;
use Example\Tasks\TaskData;
use Framework\Frontend\PageRegistry;
use Framework\Routing\RouteRegistry;
use Framework\Tests\Fixtures\Types\Fixture;
use Framework\Tests\Fixtures\Types\IndexProps;
use Framework\Types\ContractGenerator;
use Framework\Types\ExportSelection;
use Framework\Types\RouteGenerator;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class GeneratorTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/framework-types-' . bin2hex(random_bytes(12));
        self::assertTrue(mkdir($this->root, 0700));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->root);
    }

    public function testColdGenerationUsesRealCompositionAndExplicitTypedPages(): void
    {
        $builder = Fixture::builder($this->root);
        $snapshot = $builder->declare();
        $generator = new ContractGenerator();
        $selection = Fixture::selection();
        $files = $generator->generate($snapshot, $selection);
        self::assertSame($files, $generator->generate($snapshot, new ExportSelection(
            array_reverse($selection->types),
            array_reverse($selection->routes),
            array_reverse($selection->pages),
        )));
        self::assertStringContainsString('export type CreateTaskWire', $files['contracts']);
        self::assertStringContainsString('readonly tasks: TaskData[]', $files['contracts']);
        self::assertStringNotContainsString('internal', $files['contracts']);
        self::assertStringContainsString('"Tasks/Index": IndexProps & ProtocolProps & { readonly csrf: string }', $files['pages']);
        self::assertStringContainsString('"Tasks/Show": ShowProps & ProtocolProps & { readonly csrf: string };', $files['pages']);
        self::assertStringNotContainsString('Literal', $files['pages']);
        self::assertStringContainsString('"probe.slug"', $files['routes']);
        self::assertStringNotContainsString('probe.closure', $files['routes']);
        self::assertStringNotContainsString('TaskController', $files['routes']);
        self::assertDirectoryDoesNotExist($this->root . '/storage');
        self::assertDirectoryDoesNotExist($this->root . '/public');

        $application = $builder->build();
        self::assertSame($snapshot, $application->declarations());
        self::assertSame($snapshot->metadataFor('routing', 'routes'), $application->get(RouteRegistry::class)->metadata());
        self::assertSame($snapshot->metadataFor('frontend', 'pages'), $application->get(PageRegistry::class)->metadata());
        $this->expectExceptionMessage('Runtime resolution forbidden.');
        $application->get(TaskController::class);
    }

    public function testActualPagesAreTypedAndLiteralPagesRemainExcluded(): void
    {
        $root = dirname(__DIR__, 3) . '/examples/tasks';
        $selection = require $root . '/type-exports.php';
        self::assertInstanceOf(ExportSelection::class, $selection);
        $snapshot = TaskApplication::configure($root)->declare();
        $files = (new ContractGenerator())->generate($snapshot, $selection);
        self::assertStringContainsString('"Tasks/Index": IndexProps & ProtocolProps & { readonly csrf: string }', $files['pages']);
        self::assertStringContainsString('"Tasks/Show": ShowProps & ProtocolProps & { readonly csrf: string };', $files['pages']);
        self::assertStringNotContainsString('backUrl', $files['contracts']);
        self::assertStringNotContainsString('action:', $files['contracts']);
        $literal = Fixture::builder($this->root)->declare();
        $this->expectExceptionMessage('Literal page cannot be typed');
        (new ContractGenerator())->generate($literal, new ExportSelection([], [], [['component' => 'Literal', 'csrf' => false]]));
    }

    public function testPageClassIdentityAgreesWithRuntime(): void
    {
        self::assertTrue(class_exists(IndexProps::class));
        $registry = new PageRegistry();
        $registry->add('Tasks/Index', strtolower(IndexProps::class));
        $registry->add('Tasks/Alternate', '\\' . IndexProps::class);
        $registry->freeze();
        foreach (['Tasks/Index', 'Tasks/Alternate'] as $component) {
            $registry->assertPage(new \Framework\Frontend\PageResult($component, new IndexProps([])));
        }
        self::assertSame([IndexProps::class, IndexProps::class], array_column($registry->metadata(), 'propsClass'));
        $snapshot = new \Framework\Core\Declarations($this->root, [], [], [
            ['owner' => 'frontend', 'key' => 'pages', 'value' => $registry->metadata()],
        ]);
        $files = (new ContractGenerator())->generate($snapshot, new ExportSelection([
            ['class' => IndexProps::class, 'name' => 'IndexProps'],
            ['class' => TaskData::class, 'name' => 'TaskData'],
        ], [], [['component' => 'Tasks/Index', 'csrf' => false]]));
        self::assertStringContainsString('"Tasks/Index": IndexProps & ProtocolProps;', $files['pages']);
    }

    public function testUnknownAndDuplicateExportsFail(): void
    {
        $snapshot = Fixture::builder($this->root)->declare();
        $generator = new ContractGenerator();
        foreach ([
            new ExportSelection([], ['unknown']),
            new ExportSelection([], [], [['component' => 'unknown', 'csrf' => false]]),
            new ExportSelection([], [], [['component' => 'Tasks/Index', 'csrf' => false]]),
            new ExportSelection([], ['probe.closure']),
        ] as $selection) {
            try {
                $generator->generate($snapshot, $selection);
                self::fail('Unexpected valid selection.');
            } catch (InvalidArgumentException|LogicException $error) {
                self::assertNotSame('', $error->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        new ExportSelection([
            ['class' => TaskData::class, 'name' => 'Same'],
            ['class' => IndexProps::class, 'name' => 'Same'],
        ], []);
    }

    public function testDuplicateCanonicalClassFailsEvenWithDifferentCase(): void
    {
        $snapshot = Fixture::builder($this->root)->declare();
        self::assertTrue(class_exists(TaskData::class));
        $alias = strtolower(TaskData::class);
        self::assertTrue(class_exists($alias));
        $this->expectExceptionMessage('Duplicate canonical type export');
        (new ContractGenerator())->generate($snapshot, new ExportSelection([
            ['class' => TaskData::class, 'name' => 'TaskData'],
            ['class' => $alias, 'name' => 'TaskAlias'],
        ], []));
    }

    public function testUnsupportedRouteProfilesFailClosed(): void
    {
        $snapshot = Fixture::builder($this->root)->declare();
        $show = null;
        foreach ($snapshot->metadataFor('routing', 'routes') as $route) {
            if (is_array($route) && ($route['name'] ?? null) === 'tasks.show') {
                $show = $route;
            }
        }
        self::assertIsArray($show);
        $generator = new RouteGenerator();
        foreach ([
            ['path' => '/x/../tasks/{id}'],
            ['path' => '/x/%2F/{id}'],
            ['constraints' => ['id' => '[0-9]+']],
            ['parameters' => ['missing']],
        ] as $mutation) {
            try {
                $generator->generate(['tasks.show' => array_replace($show, $mutation)]);
                self::fail('Unsupported route accepted.');
            } catch (LogicException $error) {
                self::assertNotSame('', $error->getMessage());
            }
        }
    }

    public function testUnsupportedAndMissingReferenceTypesFailBeforeOutput(): void
    {
        $snapshot = Fixture::builder($this->root)->declare();
        $generator = new ContractGenerator();
        foreach ([
            ['class' => FloatDto::class, 'name' => 'FloatDto'],
            ['class' => MapDto::class, 'name' => 'MapDto'],
            ['class' => NullableDto::class, 'name' => 'NullableDto'],
            ['class' => RawDto::class, 'name' => 'RawDto'],
            ['class' => IndexProps::class, 'name' => 'IndexProps'],
        ] as $type) {
            try {
                $generator->generate($snapshot, new ExportSelection([$type], []));
                self::fail('Unsupported contract accepted: ' . $type['name']);
            } catch (LogicException $error) {
                self::assertNotSame('', $error->getMessage());
            }
        }
    }
}

final readonly class FloatDto
{
    public function __construct(public float $value)
    {
    }
}

final readonly class MapDto
{
    /** @param array<string, string> $value */
    public function __construct(public array $value)
    {
    }
}

final readonly class NullableDto
{
    public function __construct(public ?string $value)
    {
    }
}

final readonly class RawDto
{
    public function __construct(#[\Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType('any')] public string $value)
    {
    }
}
