<?php

declare(strict_types=1);

namespace Sloyka\Tests\Integration\Http;

use PHPUnit\Framework\TestCase;

final class SapiBoundaryTest extends TestCase
{
    public function testRealSapiDoesNotLeakPrematureOutputHeadersOrCookies(): void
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

        $process = proc_open(
            [PHP_BINARY, '-S', $address, __DIR__ . '/../../Fixtures/Http/sapi-boundary.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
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
            $this->assertTrue($ready, 'PHP SAPI did not start.');

            foreach (['/headers-failure', '/headers-success', '/flush-failure', '/flush-success', '/status-success', '/handler-headers-failure', '/handler-flush-failure'] as $path) {
                [$body, $headers] = self::request($address, $path);
                $this->assertStringContainsString(' 500 ', $headers[0]);
                $this->assertSame('Internal Server Error', $body);
                $raw = strtolower(implode("\n", $headers));
                $this->assertStringNotContainsString('x-private-detail', $raw);
                $this->assertStringNotContainsString('set-cookie:', $raw);
                $this->assertStringNotContainsString('x-native-response', $raw);
            }

            [$body, $headers] = self::request($address, '/normal');
            $this->assertStringContainsString(' 200 ', $headers[0]);
            $this->assertSame('normal', $body);
            $raw = strtolower(implode("\n", $headers));
            $this->assertStringContainsString('x-native-response: present', $raw);
            $this->assertStringContainsString('set-cookie: native=allowed', $raw);

            [$body, $headers] = self::request($address, '/flush-failure', 'HEAD');
            $this->assertStringContainsString(' 500 ', $headers[0]);
            $this->assertSame('', $body);
        } finally {
            proc_terminate($process);
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($process);
        }
    }

    public function testRealSapiDiagnosticsAreLocalBoundedAndFailClosed(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($socket);
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $this->assertIsString($address);
        $env = getenv();
        $env['SLOYKA_TEST_DEBUG'] = '1';
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=1', '-S', $address, __DIR__ . '/../../Fixtures/Http/diagnostic-sapi.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            env_vars: $env,
        );
        $this->assertIsResource($process);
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
            $this->assertTrue($ready);
            foreach (['/bootstrap', '/controller', '/di', '/prepare', '/middleware', '/cleanup', '/headers', '/deep'] as $path) {
                [$body, $headers] = self::request($address, $path, extraHeaders: "X-Inertia: true\r\nAccept: application/json\r\nCookie: private=REQUEST_COOKIE_CANARY\r\n");
                $raw = strtolower(implode("\n", $headers));
                $this->assertStringContainsString(' 500 ', $headers[0]);
                $this->assertStringContainsString('Local diagnostics', $body, $path);
                $this->assertStringContainsString('content-type: text/html', $raw);
                $this->assertStringContainsString('no-store', $raw);
                $this->assertStringNotContainsString('x-inertia:', $raw);
                $this->assertStringNotContainsString('set-cookie:', $raw);
                $this->assertStringNotContainsString('x-private:', $raw);
                $this->assertStringNotContainsString('PRIVATE_CANARY', $body . $raw);
                $this->assertStringNotContainsString('REQUEST_COOKIE_CANARY', $body);
                $this->assertLessThan(8192, strlen($body));
                $this->assertLessThanOrEqual(12, substr_count($body, '<li>'));
            }
            foreach (['/before-config', '/controller'] as $path) {
                [$body, $headers] = self::request($address, $path, extraHeaders: $path === '/controller' ? "X-Forwarded-For: 127.0.0.1\r\n" : '');
                $this->assertStringContainsString(' 500 ', $headers[0]);
                $this->assertSame('Internal Server Error', $body);
            }
            foreach (['/invalid-policy-null', '/invalid-policy-scalar', '/invalid-policy-object', '/invalid-policy-clean'] as $path) {
                foreach (['GET', 'HEAD'] as $method) {
                    [$body, $headers] = self::request($address, $path, $method);
                    $this->assertStringContainsString(' 500 ', $headers[0], $path . ' ' . $method);
                    $this->assertSame($method === 'HEAD' ? '' : 'Internal Server Error', $body);
                    $raw = strtolower(implode("\n", $headers));
                    $this->assertStringNotContainsString('x-private:', $raw);
                    $this->assertStringNotContainsString('set-cookie:', $raw);
                }
            }
            [$body, $headers] = self::request($address, '/controller', 'HEAD');
            $this->assertStringContainsString(' 500 ', $headers[0]);
            $this->assertSame('', $body);
            $this->assertStringContainsString('no-store', strtolower(implode("\n", $headers)));
            [$body, $headers] = self::request($address, '/input');
            $this->assertStringContainsString(' 400 ', $headers[0]);
            $this->assertSame('Bad Request', $body);
            [$body, $headers] = self::request($address, '/');
            $this->assertStringContainsString(' 200 ', $headers[0]);
            $this->assertSame('ok', $body);
        } finally {
            proc_terminate($process);
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($process);
        }
    }

    /**
     * @return array{string, list<string>}
     */
    private static function request(string $address, string $path, string $method = 'GET', string $extraHeaders = ''): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => "Host: localhost\r\nConnection: close\r\n" . $extraHeaders,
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
