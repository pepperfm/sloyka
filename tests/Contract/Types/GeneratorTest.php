<?php

declare(strict_types=1);

namespace Sloyka\Tests\Contract\Types;

use Example\Tasks\TaskApplication;
use Example\Tasks\TaskController;
use Example\Tasks\TaskData;
use Sloyka\Core\Arrayable;
use Sloyka\Core\Composition\Declarations;
use Sloyka\Frontend\Pages\PageRegistry;
use Sloyka\Routing\Routes\RouteRegistry;
use Sloyka\Tests\Fixtures\Types\Fixture;
use Sloyka\Tests\Fixtures\Types\IndexProps;
use Sloyka\Types\ContractGenerator;
use Sloyka\Types\Exports\ExportSelection;
use Sloyka\Types\RouteGenerator;
use PHPUnit\Framework\TestCase;

final class GeneratorTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/framework-types-' . bin2hex(random_bytes(12));
        $this->assertTrue(mkdir($this->root, 0700));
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
        $this->assertSame($files, $generator->generate($snapshot, new ExportSelection(
            array_reverse($selection->types),
            array_reverse($selection->routes),
            array_reverse($selection->pages),
        )));
        $this->assertStringContainsString('export type CreateTaskWire', $files['contracts']);
        $this->assertStringContainsString('readonly tasks: TaskData[]', $files['contracts']);
        $this->assertStringNotContainsString('internal', $files['contracts']);
        $this->assertStringContainsString('"Tasks/Index": IndexProps & ProtocolProps & { readonly csrf: string }', $files['pages']);
        $this->assertStringContainsString('"Tasks/Show": ShowProps & ProtocolProps & { readonly csrf: string };', $files['pages']);
        $this->assertStringNotContainsString('Literal', $files['pages']);
        $this->assertStringContainsString('"probe.slug"', $files['routes']);
        $this->assertStringNotContainsString('probe.closure', $files['routes']);
        $this->assertStringNotContainsString('TaskController', $files['routes']);
        $this->assertDirectoryDoesNotExist($this->root . '/storage');
        $this->assertDirectoryDoesNotExist($this->root . '/public');

        $application = $builder->build();
        $this->assertSame($snapshot, $application->declarations());
        $this->assertSame($snapshot->metadataFor('routing', 'routes'), $application->get(RouteRegistry::class)->metadata());
        $this->assertSame($snapshot->metadataFor('frontend', 'pages'), $application->get(PageRegistry::class)->metadata());
        $this->expectExceptionMessage('Runtime resolution forbidden.');
        $application->get(TaskController::class);
    }

    public function testActualPagesAreTypedAndLiteralPagesRemainExcluded(): void
    {
        $root = dirname(__DIR__, 3) . '/examples/tasks-current';
        $selection = require $root . '/type-exports.php';
        $this->assertInstanceOf(ExportSelection::class, $selection);
        $snapshot = TaskApplication::configure($root)->declare();
        $files = new ContractGenerator()->generate($snapshot, $selection);
        $this->assertStringContainsString('"Tasks/Index": IndexProps & ProtocolProps & { readonly csrf: string }', $files['pages']);
        $this->assertStringContainsString('"Tasks/Show": ShowProps & ProtocolProps & { readonly csrf: string };', $files['pages']);
        $this->assertStringNotContainsString('backUrl', $files['contracts']);
        $this->assertStringNotContainsString('action:', $files['contracts']);
        $literal = Fixture::builder($this->root)->declare();
        $this->expectExceptionMessage('Literal page cannot be typed');
        new ContractGenerator()->generate($literal, new ExportSelection([], [], [['component' => 'Literal', 'csrf' => false]]));
    }

    public function testPageClassIdentityAgreesWithRuntime(): void
    {
        $this->assertTrue(class_exists(IndexProps::class));
        $registry = new PageRegistry();
        $registry->add('Tasks/Index', strtolower(IndexProps::class));
        $registry->add('Tasks/Alternate', '\\' . IndexProps::class);
        $registry->freeze();
        foreach (['Tasks/Index', 'Tasks/Alternate'] as $component) {
            $registry->assertPage(new \Sloyka\Frontend\Pages\PageResult($component, new IndexProps([])));
        }
        $this->assertSame([IndexProps::class, IndexProps::class], array_column($registry->metadata(), 'propsClass'));
        $snapshot = new \Sloyka\Core\Composition\Declarations($this->root, [], [], [
            ['owner' => 'frontend', 'key' => 'pages', 'value' => $registry->metadata()],
        ]);
        $files = new ContractGenerator()->generate($snapshot, new ExportSelection([
            ['class' => IndexProps::class, 'name' => 'IndexProps'],
            ['class' => TaskData::class, 'name' => 'TaskData'],
        ], [], [['component' => 'Tasks/Index', 'csrf' => false]]));
        $this->assertStringContainsString('"Tasks/Index": IndexProps & ProtocolProps;', $files['pages']);
    }

    public function testReservedPageFieldsAreAllowedInOrdinaryArrayableDtos(): void
    {
        $selection = new ExportSelection([
            ['class' => ReportDto::class, 'name' => 'ReportDto'],
        ], []);
        $generator = new ContractGenerator();
        $files = $generator->generate(new Declarations($this->root, [], [], []), $selection);
        $this->assertStringContainsString('readonly errors: string', $files['contracts']);
        $this->assertStringContainsString('readonly csrf: string', $files['contracts']);

        $registry = new PageRegistry();
        $registry->add('Report', ReportDto::class);
        $registry->freeze();
        $snapshot = new Declarations($this->root, [], [], [
            ['owner' => 'frontend', 'key' => 'pages', 'value' => $registry->metadata()],
        ]);
        $this->expectExceptionMessage('Reserved page property');
        $generator->generate($snapshot, $selection);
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
                $this->fail('Unexpected valid selection.');
            } catch (\InvalidArgumentException|\LogicException $error) {
                $this->assertNotSame('', $error->getMessage());
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        new ExportSelection([
            ['class' => TaskData::class, 'name' => 'Same'],
            ['class' => IndexProps::class, 'name' => 'Same'],
        ], []);
    }

    public function testDuplicateCanonicalClassFailsEvenWithDifferentCase(): void
    {
        $snapshot = Fixture::builder($this->root)->declare();
        $this->assertTrue(class_exists(TaskData::class));
        $alias = strtolower(TaskData::class);
        $this->assertTrue(class_exists($alias));
        $this->expectExceptionMessage('Duplicate canonical type export');
        new ContractGenerator()->generate($snapshot, new ExportSelection([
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
        $this->assertIsArray($show);
        $generator = new RouteGenerator();
        foreach ([
            ['path' => '/x/../tasks/{id}'],
            ['path' => '/x/%2F/{id}'],
            ['constraints' => ['id' => '[0-9]+']],
            ['parameters' => ['missing']],
        ] as $mutation) {
            try {
                $generator->generate(['tasks.show' => array_replace($show, $mutation)]);
                $this->fail('Unsupported route accepted.');
            } catch (\LogicException $error) {
                $this->assertNotSame('', $error->getMessage());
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
                $this->fail('Unsupported contract accepted: ' . $type['name']);
            } catch (\LogicException $error) {
                $this->assertNotSame('', $error->getMessage());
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
    /**
     * @param array<string, string> $value
     */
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

final readonly class ReportDto implements Arrayable
{
    public function __construct(public string $errors, public string $csrf)
    {
    }

    /**
     * @return array{errors: string, csrf: string}
     */
    public function toArray(): array
    {
        return ['errors' => $this->errors, 'csrf' => $this->csrf];
    }
}
