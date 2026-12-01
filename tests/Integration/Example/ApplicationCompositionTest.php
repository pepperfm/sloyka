<?php

declare(strict_types=1);

namespace Framework\Tests\Integration\Example;

use App\DTO\DashboardProps;
use Framework\Database\DatabaseModule;
use Framework\Frontend\PageRegistry;
use Framework\Session\SessionConfig;
use Framework\Session\SessionModule;
use Framework\Types\ContractGenerator;
use Framework\Types\ExportSelection;
use PHPUnit\Framework\TestCase;

final class ApplicationCompositionTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../Fixtures/ApplicationArchitecture';

    public function testOneCompositionRootSupportsMetadataWithoutRuntimeResources(): void
    {
        $loader = require self::ROOT . '/autoload.php';
        try {
            $builder = require self::ROOT . '/bootstrap/app.php';
            $snapshot = $builder->with(
                new DatabaseModule(static fn () => throw new \LogicException('Database must not be resolved.')),
                new SessionModule(new SessionConfig(self::ROOT . '/missing', self::ROOT . '/public')),
            )->declare();

            self::assertSame([
                ['component' => 'Welcome', 'propsClass' => null],
                ['component' => 'Dashboard', 'propsClass' => DashboardProps::class],
            ], $snapshot->metadataFor('frontend', 'pages'));

            $generator = new ContractGenerator();
            $empty = $generator->generate($snapshot, new ExportSelection([], []));
            self::assertSame(ContractGenerator::HEADER . "export {};\n", $empty['contracts']);
            self::assertStringNotContainsString('Dashboard', $empty['pages']);
            $typed = $generator->generate($snapshot, new ExportSelection(
                types: [['class' => DashboardProps::class, 'name' => 'DashboardProps']],
                routes: ['home', 'dashboard'],
                pages: [['component' => 'Dashboard', 'csrf' => false]],
            ));
            self::assertStringContainsString('name: string', $typed['contracts']);
            self::assertStringContainsString('"Dashboard": DashboardProps', $typed['pages']);
            self::assertStringNotContainsString('Welcome', $typed['pages']);
            self::assertStringContainsString('/dashboard/{name}', $typed['routes']);

            $registry = $builder->build()->get(PageRegistry::class);
            self::assertSame($snapshot->metadataFor('frontend', 'pages'), $registry->metadata());
            $this->expectException(\LogicException::class);
            $registry->add('Late');
        } finally {
            $loader->unregister();
        }
    }

    public function testLiteralPageCannotBeExportedAsTyped(): void
    {
        $loader = require self::ROOT . '/autoload.php';
        try {
            $builder = require self::ROOT . '/bootstrap/app.php';
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('Literal page cannot be typed');
            (new ContractGenerator())->generate($builder->declare(), new ExportSelection(
                types: [],
                routes: [],
                pages: [['component' => 'Welcome', 'csrf' => false]],
            ));
        } finally {
            $loader->unregister();
        }
    }

    public function testDuplicatePageDeclarationIsRejected(): void
    {
        $loader = require self::ROOT . '/autoload.php';
        try {
            $registry = new PageRegistry();
            (require self::ROOT . '/routes/pages.php')($registry);
            $this->expectException(\InvalidArgumentException::class);
            $registry->add('Welcome');
        } finally {
            $loader->unregister();
        }
    }
}
