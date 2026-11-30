<?php

declare(strict_types=1);

namespace Framework\Tests\Fixtures\Types;

use Example\Tasks\CreateTaskInput;
use Example\Tasks\TaskApplication;
use Example\Tasks\TaskController;
use Example\Tasks\TaskData;
use Example\Tasks\TaskPageRenderer;
use Example\Tasks\TaskStore;
use Framework\Core\ApplicationBuilder;
use Framework\Core\Registration;
use Framework\Tests\Fixtures\Core\TestModule;
use Framework\Types\ExportSelection;
use LogicException;

use function DI\factory;

/** Тот же composition entrypoint, typed pages и дополнительные route fixtures. */
final class Fixture
{
    public static function builder(string $root): ApplicationBuilder
    {
        $example = dirname(__DIR__, 3) . '/examples/tasks';
        foreach ([$example . '/routes.php' => 'task-routes.php', __DIR__ . '/routes.php' => 'routes.php', __DIR__ . '/pages.php' => 'pages.php'] as $source => $name) {
            if (!copy($source, $root . '/' . $name)) {
                throw new LogicException('Cannot copy test declaration.');
            }
        }

        return TaskApplication::configure($root)->with(
            new TestModule('cold-guard', ['routing', 'frontend', 'session'], static function (Registration $registration): void {
                foreach ([TaskController::class, TaskStore::class, TaskPageRenderer::class] as $class) {
                    $registration->define($class, factory(static function (): never {
                        throw new LogicException('Runtime resolution forbidden.');
                    }));
                }
            }),
        );
    }

    public static function selection(): ExportSelection
    {
        return new ExportSelection(
            types: [
                ['class' => TaskData::class, 'name' => 'TaskData'],
                ['class' => CreateTaskInput::class, 'name' => 'CreateTaskWire'],
                ['class' => IndexProps::class, 'name' => 'IndexProps'],
                ['class' => ShowProps::class, 'name' => 'ShowProps'],
            ],
            routes: ['tasks.index', 'tasks.show', 'tasks.store', 'tasks.complete', 'probe.slug'],
            pages: [
                ['component' => 'Tasks/Index', 'csrf' => true],
                ['component' => 'Tasks/Show', 'csrf' => true],
            ],
        );
    }
}
