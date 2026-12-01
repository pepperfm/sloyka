<?php

declare(strict_types=1);

namespace Framework\Tests\Integration\Example;

use PHPUnit\Framework\TestCase;

final class ApplicationCompositionSapiTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../Fixtures/ApplicationArchitecture';

    public function testRealHttpAndInertiaNavigation(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new \RuntimeException('Cannot reserve loopback port.');
        }

        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        if ($address === false) {
            throw new \RuntimeException('Cannot obtain loopback address.');
        }

        $env = getenv();
        $env['SLOYKA_VITE_ORIGIN'] = 'http://127.0.0.1:45173';
        unset($env['PHP_CLI_SERVER_WORKERS']);
        $process = proc_open(
            [PHP_BINARY, '-S', $address, '-t', self::ROOT . '/public', self::ROOT . '/public/index.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            env_vars: $env,
        );

        if (!is_resource($process)) {
            throw new \RuntimeException('Cannot start PHP SAPI.');
        }

        try {
            $ready = false;
            for ($attempt = 0; $attempt < 50; $attempt++) {
                $connection = @stream_socket_client('tcp://' . $address, timeout: 0.1);
                if (is_resource($connection)) {
                    fclose($connection);
                    $ready = true;
                    break;
                }
                usleep(50_000);
            }
            self::assertTrue($ready);

            [$body, $headers] = self::request($address, '/');
            self::assertStringContainsString(' 200 ', $headers[0]);
            self::assertStringContainsString('"component":"Welcome"', $body);
            self::assertStringContainsString('/build/resources/js/app.ts', $body);

            [$body, $headers] = self::request($address, '/dashboard/Ada', true);
            self::assertStringContainsString(' 200 ', $headers[0]);
            self::assertContains('x-inertia: true', array_map('strtolower', $headers));
            self::assertStringContainsString('"component":"Dashboard"', $body);
            self::assertStringContainsString('"name":"Ada"', $body);
            foreach (['/unknown' => 500, '/mismatch' => 500, '/missing' => 404] as $path => $status) {
                [, $headers] = self::request($address, $path, true);
                self::assertStringContainsString(' ' . $status . ' ', $headers[0]);
                self::assertNotContains('x-inertia: true', array_map('strtolower', $headers));
            }
        } finally {
            proc_terminate($process);
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($process);
        }
    }

    /** @return array{string, list<string>} */
    private static function request(string $address, string $path, bool $inertia = false): array
    {
        $header = "Host: localhost\r\nConnection: close\r\n";
        if ($inertia) {
            $header .= "X-Inertia: true\r\nX-Inertia-Version: dev\r\n";
        }

        $context = stream_context_create(['http' => [
            'header' => $header,
            'ignore_errors' => true,
            'timeout' => 3,
        ]]);
        $body = file_get_contents('http://' . $address . $path, context: $context);
        $headers = http_get_last_response_headers();
        if ($body === false || $headers === null || $headers === []) {
            throw new \RuntimeException('Missing SAPI response.');
        }

        return [$body, $headers];
    }
}
