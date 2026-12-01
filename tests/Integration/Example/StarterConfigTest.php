<?php

declare(strict_types=1);

namespace Sloyka\Tests\Integration\Example;

use Sloyka\Database\Connection\DatabaseConfig;
use Sloyka\Frontend\Vite\ViteConfig;
use PHPUnit\Framework\TestCase;

final class StarterConfigTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../../sloyka-installer/templates/vue/config';

    private const array PROFILE = [
        'SLOYKA_DB_NAME' => 'fixture',
        'SLOYKA_DB_USER' => 'fixture_runtime',
        'SLOYKA_DB_PASSWORD' => 'test-only',
        'SLOYKA_DB_HOST' => 'localhost',
        'SLOYKA_DB_PORT' => '5432',
    ];

    /**
     * @param array<string, string> $values
     */
    private function withEnvironment(array $values, \Closure $check): void
    {
        $keys = ['SLOYKA_APP_DEBUG', 'SLOYKA_SESSION_DIR', 'SLOYKA_VITE_ORIGIN'];
        foreach (['NAME', 'USER', 'PASSWORD', 'HOST', 'SOCKET', 'PORT'] as $name) {
            $keys[] = 'SLOYKA_DB_' . $name;
            $keys[] = 'TASKS_DB_' . $name;
        }
        $old = [];
        foreach ($keys as $key) {
            $old[$key] = getenv($key);
            putenv($key);
        }
        try {
            foreach ($values as $key => $value) {
                putenv($key . '=' . $value);
            }
            $check();
        } finally {
            foreach ($old as $key => $value) {
                putenv($value === false ? $key : $key . '=' . $value);
            }
        }
    }

    public function testDefaultAndExplicitAppAndViteConfiguration(): void
    {
        $this->withEnvironment([], static function (): void {
            $app = require self::ROOT . '/app.php';
            self::assertFalse($app['debug']);
            self::assertStringEndsWith('/storage/sessions', $app['sessionDir']);
            $vite = require self::ROOT . '/frontend.php';
            self::assertInstanceOf(ViteConfig::class, $vite);
            self::assertNull($vite->devOrigin);
        });
        $this->withEnvironment([
            'SLOYKA_APP_DEBUG' => '1',
            'SLOYKA_SESSION_DIR' => '/tmp/private session',
            'SLOYKA_VITE_ORIGIN' => 'http://127.0.0.1:5173',
        ], static function (): void {
            $app = require self::ROOT . '/app.php';
            self::assertTrue($app['debug']);
            self::assertSame('/tmp/private session', $app['sessionDir']);
            $vite = require self::ROOT . '/frontend.php';
            self::assertInstanceOf(ViteConfig::class, $vite);
            self::assertSame('http://127.0.0.1:5173', $vite->devOrigin);
        });
    }

    public function testInvalidAppAndFrontendSettingsAreRejected(): void
    {
        foreach ([
            ['SLOYKA_APP_DEBUG', 'true', 'app.php'],
            ['SLOYKA_SESSION_DIR', 'relative', 'app.php'],
            ['SLOYKA_SESSION_DIR', '/tmp/../other', 'app.php'],
            ['SLOYKA_VITE_ORIGIN', 'https://external.example:5173', 'frontend.php'],
            ['SLOYKA_VITE_ORIGIN', 'http://localhost:65536', 'frontend.php'],
        ] as [$key, $value, $file]) {
            $this->withEnvironment([$key => $value], static function () use ($key, $file): void {
                try {
                    require self::ROOT . '/' . $file;
                    self::fail('Invalid config accepted.');
                } catch (\InvalidArgumentException $error) {
                    self::assertStringContainsString($key, $error->getMessage());
                }
            });
        }
    }

    public function testExplicitDatabaseProfileAndNoMixedLegacyProfile(): void
    {
        $this->withEnvironment(self::PROFILE, static function (): void {
            $config = (require self::ROOT . '/database.php')(allowLocal: false);
            self::assertInstanceOf(DatabaseConfig::class, $config);
            self::assertSame('fixture', $config->database);
            self::assertSame('fixture_runtime', $config->user);
        });
        foreach ([
            [],
            ['SLOYKA_DB_NAME' => 'fixture'],
            self::PROFILE + ['TASKS_DB_NAME' => 'legacy'],
            array_replace(self::PROFILE, ['SLOYKA_DB_PORT' => '65536']),
            self::PROFILE + ['SLOYKA_DB_SOCKET' => '/tmp/socket'],
        ] as $values) {
            $this->withEnvironment($values, static function (): void {
                try {
                    (require self::ROOT . '/database.php')(allowLocal: false);
                    self::fail('Invalid database configuration accepted.');
                } catch (\InvalidArgumentException $error) {
                    self::assertStringNotContainsString('test-only', $error->getMessage());
                }
            });
        }
    }

    public function testLocalRuntimeProfileIsNeverMixedWithExplicitOrOwnerEnvironment(): void
    {
        $root = sys_get_temp_dir() . '/sloyka-config-' . bin2hex(random_bytes(12));
        $this->assertTrue(mkdir($root, 0700));
        $local = $root . '/database.local.php';
        $loader = $root . '/database.php';
        try {
            $this->assertTrue(copy(self::ROOT . '/database.php', $loader));
            $values = ['name' => 'local_fixture', 'user' => 'local_runtime', 'password' => 'test-only', 'host' => 'localhost', 'port' => '5432'];
            file_put_contents($local, '<?php return ' . var_export($values, true) . ';');
            $this->withEnvironment([], static function () use ($loader): void {
                $config = (require $loader)();
                self::assertInstanceOf(DatabaseConfig::class, $config);
                self::assertSame('local_fixture', $config->database);
            });
            $this->withEnvironment(['SLOYKA_DB_NAME' => 'partial'], static function () use ($loader): void {
                try {
                    (require $loader)();
                    self::fail('Partial profile mixed with local config.');
                } catch (\InvalidArgumentException $error) {
                    self::assertStringContainsString('Missing database setting', $error->getMessage());
                }
            });
            file_put_contents($local, '<?php throw new \LogicException("Local config must not be evaluated.");');
            $this->withEnvironment(self::PROFILE, static function () use ($loader): void {
                $config = (require $loader)();
                self::assertInstanceOf(DatabaseConfig::class, $config);
                self::assertSame('fixture', $config->database);
            });
            $this->withEnvironment([], static function () use ($loader): void {
                try {
                    (require $loader)(allowLocal: false);
                    self::fail('Owner profile fell back to local configuration.');
                } catch (\InvalidArgumentException $error) {
                    self::assertStringContainsString('Migrations require an explicit', $error->getMessage());
                }
            });
        } finally {
            unlink($loader);
            unlink($local);
            rmdir($root);
        }
    }
}
