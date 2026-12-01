<?php

declare(strict_types=1);

namespace Sloyka\Tests\Integration\Console;

use Composer\Autoload\ClassLoader;
use Sloyka\Console\Skills\AiSkills;
use Sloyka\Console\Bake;
use Sloyka\Console\Generators\ScaffoldWriter;
use Sloyka\Http\Middleware\MiddlewareContract;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ScaffoldTest extends TestCase
{
    private const string SOURCE = __DIR__ . '/../../..';

    private string $root;

    private ClassLoader $loader;

    protected function setUp(): void
    {
        $this->root = realpath(sys_get_temp_dir()) . '/sloyka-generator-' . bin2hex(random_bytes(12));
        $this->assertTrue(mkdir($this->root, 0700));
        $this->assertTrue(mkdir($this->root . '/app', 0700));
        $this->assertTrue(mkdir($this->root . '/resources/js/Pages', 0700, true));
        $this->loader = new ClassLoader();
        $this->loader->addPsr4('Sloyka\Console\\', self::SOURCE . '/packages/sloyka-console/src');
        $this->loader->addPsr4('App\\', $this->root . '/app');
        $this->loader->register();
    }

    protected function tearDown(): void
    {
        $this->loader->unregister();
        $tree = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($tree as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                chmod($entry->getPathname(), 0700);
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($this->root);
    }

    private function tester(bool $vue = false): ApplicationTester
    {
        $app = Bake::application($this->root, vue: $vue, types: false, migrations: false, generators: true);
        $app->setAutoExit(false);

        return new ApplicationTester($app);
    }

    public function testAiCommandsInstallBundledSkillsWithoutLoadingApplication(): void
    {
        $instructions = "$this->root/AGENTS.md";
        file_put_contents($instructions, 'User instructions');
        $tester = $this->tester();
        $this->assertSame(0, $tester->run(['command' => 'ai:install'], ['interactive' => false]));
        $sources = AiSkills::installed();
        $this->assertCount(9, $sources);
        foreach ($sources as $name => $source) {
            $this->assertSame($source, file_get_contents("$this->root/.agents/skills/$name/SKILL.md"));
        }
        $this->assertSame('User instructions', file_get_contents($instructions));
        $this->assertSame(0, $tester->run(['command' => 'ai:install', '--agent' => 'claude'], ['interactive' => false]));
        $this->assertFileExists("$this->root/.claude/skills/sloyka-development/SKILL.md");
        $this->assertSame(1, $tester->run(['command' => 'ai:update', '--agent' => 'unknown'], ['interactive' => false]));
        $this->assertFileDoesNotExist("$this->root/bootstrap/app.php");
    }

    public function testAiUpdatePreservesUserChangesAndUnownedFiles(): void
    {
        $first = "---\nname: sloyka-http\ndescription: HTTP\n---\n\nFirst\n";
        $second = str_replace('First', 'Second', $first);
        $source = ['sloyka-http' => $first];
        AiSkills::sync($this->root, 'codex', false, $source);
        $directory = "$this->root/.agents/skills";
        $file = "$directory/sloyka-http/SKILL.md";
        $manifest = "$directory/.sloyka-skills.json";
        $this->assertSame($first, file_get_contents($file));
        $this->assertSame(['Unchanged sloyka-http'], AiSkills::sync($this->root, 'codex', false, ['sloyka-http' => $second]));
        $this->assertSame($first, file_get_contents($file));
        $this->assertSame(['Updated sloyka-http'], AiSkills::sync($this->root, 'codex', true, ['sloyka-http' => $second]));
        $this->assertSame($second, file_get_contents($file));
        $state = file_get_contents($manifest);

        file_put_contents($file, 'User edits');
        mkdir("$directory/sloyka-routing");
        file_put_contents("$directory/sloyka-routing/SKILL.md", 'My own skill');
        $routing = "---\nname: sloyka-routing\ndescription: Routes\n---\n";
        $messages = AiSkills::sync($this->root, 'codex', true, ['sloyka-http' => $first, 'sloyka-routing' => $routing]);
        $this->assertSame(['Preserved user skill sloyka-http', 'Preserved user skill sloyka-routing'], $messages);
        $this->assertSame('User edits', file_get_contents($file));
        $this->assertSame('My own skill', file_get_contents("$directory/sloyka-routing/SKILL.md"));
        $this->assertSame($state, file_get_contents($manifest));
    }

    public function testAiInstallRejectsLinkedDestination(): void
    {
        $source = ['sloyka-http' => "---\nname: sloyka-http\ndescription: HTTP\n---\n"];
        mkdir("$this->root/outside");
        symlink("$this->root/outside", "$this->root/.agents");
        $this->expectException(\RuntimeException::class);
        AiSkills::sync($this->root, 'codex', false, $source);
    }

    public function testGeneratorsCreateAutoloadableClassesWithoutBootstrap(): void
    {
        $tester = $this->tester();
        $classes = [
            'controller' => ['Fixture/Response', 'Http/Controllers/Fixture/Response'],
            'middleware' => ['Fixture\Middleware', 'Http/Middleware/Fixture/Middleware'],
            'model' => ['Fixture/Record', 'Models/Fixture/Record'],
            'service' => ['Fixture/Worker', 'Services/Fixture/Worker'],
            'repository' => ['Fixture/Store', 'Repositories/Fixture/Store'],
            'dto' => ['Fixture/Payload', 'DTO/Fixture/Payload'],
        ];
        foreach ($classes as $kind => [$name, $path]) {
            $this->assertSame(0, $tester->run(['command' => 'make:' . $kind, 'name' => $name], ['interactive' => false]));
            $this->assertStringContainsString('Created app/' . $path . '.php', $tester->getDisplay());
            $class = 'App\\' . str_replace('/', '\\', $path);
            $this->assertTrue(class_exists($class));
            $this->assertSame($this->root . '/app/' . $path . '.php', new \ReflectionClass($class)->getFileName());
            $instance = new $class();
            if ($kind === 'controller') {
                $this->assertIsCallable($instance);
                $this->assertInstanceOf(Response::class, $instance());
            } elseif ($kind === 'middleware') {
                $this->assertInstanceOf(MiddlewareContract::class, $instance);
                $response = new Response('next');
                $this->assertSame($response, $instance->handle(Request::create('/'), static fn() => $response));
            }
        }
        $this->assertFalse(is_file($this->root . '/bootstrap/app.php'));
    }

    public function testVuePageIsExplicitlyOptInAndDoesNotMutateRoutes(): void
    {
        $http = Bake::application($this->root, generators: true);
        $this->assertFalse($http->has('make:page'));
        $vue = Bake::application($this->root, vue: true, types: false, migrations: false, generators: true);
        $this->assertTrue($vue->has('make:page'));
        $this->assertTrue(mkdir($this->root . '/routes'));
        $routes = $this->root . '/routes/web.php';
        $pages = $this->root . '/routes/pages.php';
        $exports = $this->root . '/type-exports.php';
        foreach ([$routes, $pages, $exports] as $path) {
            file_put_contents($path, 'unchanged');
        }
        $tester = $this->tester(true);
        $this->assertSame(0, $tester->run(['command' => 'make:page', 'name' => 'Admin/Dashboard'], ['interactive' => false]));
        $this->assertStringContainsString("routes/pages.php: \$pages->add('Admin/Dashboard');", $tester->getDisplay());
        $this->assertStringContainsString("Page::render('Admin/Dashboard')", $tester->getDisplay());
        $file = $this->root . '/resources/js/Pages/Admin/Dashboard.vue';
        $before = file_get_contents($file);
        $this->assertIsString($before);
        $this->assertStringContainsString('<UContainer', $before);
        foreach (['Admin/Dashboard', 'Admin/DASHBOARD', 'Admin\Escape', '../Outside', '<Script>', 'Admin/../Escape'] as $name) {
            $this->assertNotSame(0, $tester->run(['command' => 'make:page', 'name' => $name], ['interactive' => false]));
        }
        $this->assertSame($before, file_get_contents($file));
        foreach ([$routes, $pages, $exports] as $path) {
            $this->assertSame('unchanged', file_get_contents($path));
        }
    }

    public function testRejectsInvalidAndReservedNamesBeforeCreatingAnyDirectory(): void
    {
        $tester = $this->tester();
        foreach ([
            '', 'lowercase', '/Absolute', '../Outside', 'Admin/../Escape', 'Admin//Empty',
            'Admin\Mixed/Name', 'File.php', 'Admin/', 'Int', 'Self', 'Class', 'Match',
            'Admin/Parent', 'CON', 'NUL', "Bad\0Name", str_repeat('A', 81),
            'A/B/C/D/E/F/G/H/I',
        ] as $name) {
            $this->assertNotSame(0, $tester->run(['command' => 'make:service', 'name' => $name], ['interactive' => false]));
        }
        $this->assertDirectoryDoesNotExist($this->root . '/app/Services');
    }

    public function testExistingFileHardlinkDanglingLinkDirectoryLinkAndCaseCollisionAreRejected(): void
    {
        $tester = $this->tester();
        $outside = $this->root . '/outside';
        $this->assertTrue(mkdir($outside, 0700));
        file_put_contents($outside . '/Canary.php', 'unchanged');
        $this->assertTrue(mkdir($this->root . '/app/Services'));
        $services = $this->root . '/app/Services';
        $this->assertTrue(link($outside . '/Canary.php', $services . '/Linked.php'));
        $this->assertTrue(symlink($outside . '/missing.php', $services . '/Dangling.php'));
        $this->assertTrue(symlink($outside, $services . '/Alias'));
        file_put_contents($services . '/Existing.php', 'existing');
        $this->assertTrue(mkdir($services . '/MixedCase'));
        foreach (['Linked', 'Dangling', 'Alias/Escape', 'Existing', 'EXISTING', 'MIXEDCASE/Escape'] as $name) {
            $this->assertNotSame(0, $tester->run(['command' => 'make:service', 'name' => $name], ['interactive' => false]));
        }
        $this->assertSame('unchanged', file_get_contents($outside . '/Canary.php'));
        $this->assertSame('existing', file_get_contents($services . '/Existing.php'));
        $this->assertFileDoesNotExist($outside . '/missing.php');
        $this->assertFileDoesNotExist($outside . '/Escape.php');
        $this->assertTrue(chmod($services, 0777));
        try {
            $this->assertNotSame(0, $tester->run(['command' => 'make:service', 'name' => 'Unsafe'], ['interactive' => false]));
        } finally {
            chmod($services, 0700);
        }
        $this->assertFileDoesNotExist($services . '/Unsafe.php');
    }

    public function testRejectsSymlinkRootAndUnsafePublicWriterTarget(): void
    {
        $alias = $this->root . '/alias';
        $this->assertTrue(symlink($this->root, $alias));
        try {
            new ScaffoldWriter($alias);
            $this->fail('Symlink root accepted.');
        } catch (\RuntimeException) {
            $this->assertTrue(is_link($alias));
        }
        $this->expectException(\InvalidArgumentException::class);
        new ScaffoldWriter($this->root)->write(['app', '..'], ['Escape'], '.php', 'invalid');
    }

    public function testWriteFailureRemovesOnlyOwnedPartialFileAndDirectories(): void
    {
        $source = <<<'PHP'
            require $argv[1] . '/vendor/autoload.php';
            $loader = new \Composer\Autoload\ClassLoader();
            $loader->addPsr4('Sloyka\\Console\\', $argv[1] . '/packages/sloyka-console/src');
            $loader->register();
            pcntl_signal(SIGXFSZ, SIG_IGN);
            if (!posix_setrlimit(POSIX_RLIMIT_FSIZE, 16, 16)) exit(3);
            try {
                \Sloyka\Console\Generators\PhpScaffold::generate(
                    new \Sloyka\Console\Generators\ScaffoldWriter($argv[2]), 'service', 'Partial/Failure'
                );
                exit(4);
            } catch (\RuntimeException) {
                exit(0);
            }
            PHP;
        $canary = $this->root . '/app/Canary.php';
        file_put_contents($canary, 'unchanged');
        $process = proc_open(
            [PHP_BINARY, '-r', $source, (realpath(self::SOURCE) ?: throw new \RuntimeException('Missing source root.')), $this->root],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($process);
        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process));
        $this->assertDirectoryDoesNotExist($this->root . '/app/Services');
        $this->assertSame('unchanged', file_get_contents($canary));
    }
}
