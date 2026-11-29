<?php

declare(strict_types=1);

namespace Framework\Tests\Integration\Http;

use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SapiBoundaryTest extends TestCase
{
    public function testRealSapiDoesNotLeakPrematureOutputHeadersOrCookies(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('Cannot reserve loopback port.');
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        if ($address === false) {
            throw new RuntimeException('Cannot obtain loopback address.');
        }

        $process = proc_open(
            [PHP_BINARY, '-S', $address, __DIR__ . '/../../Fixtures/Http/sapi-boundary.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot start PHP SAPI.');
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
            self::assertTrue($ready, 'PHP SAPI did not start.');

            foreach (['/headers-failure', '/headers-success', '/flush-failure', '/flush-success', '/status-success', '/handler-headers-failure', '/handler-flush-failure'] as $path) {
                [$body, $headers] = self::request($address, $path);
                self::assertStringContainsString(' 500 ', $headers[0]);
                self::assertSame('Internal Server Error', $body);
                $raw = strtolower(implode("\n", $headers));
                self::assertStringNotContainsString('x-private-detail', $raw);
                self::assertStringNotContainsString('set-cookie:', $raw);
                self::assertStringNotContainsString('x-native-response', $raw);
            }

            [$body, $headers] = self::request($address, '/normal');
            self::assertStringContainsString(' 200 ', $headers[0]);
            self::assertSame('normal', $body);
            $raw = strtolower(implode("\n", $headers));
            self::assertStringContainsString('x-native-response: present', $raw);
            self::assertStringContainsString('set-cookie: native=allowed', $raw);

            [$body, $headers] = self::request($address, '/flush-failure', 'HEAD');
            self::assertStringContainsString(' 500 ', $headers[0]);
            self::assertSame('', $body);
        } finally {
            proc_terminate($process);
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($process);
        }
    }

    /** @return array{string, list<string>} */
    private static function request(string $address, string $path, string $method = 'GET'): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => "Host: localhost\r\nConnection: close\r\n",
            'ignore_errors' => true,
            'timeout' => 3,
        ]]);
        $body = file_get_contents('http://' . $address . $path, context: $context);
        $headers = http_get_last_response_headers();
        if ($body === false || $headers === null || $headers === []) {
            throw new RuntimeException('Missing SAPI response.');
        }

        return [$body, $headers];
    }
}
