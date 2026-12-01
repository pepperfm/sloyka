<?php

declare(strict_types=1);

namespace Sloyka\Tests\Integration\Example;

use PHPUnit\Framework\TestCase;

final class MinimalHttpTest extends TestCase
{
    public function testExampleThroughRealSapi(): void
    {
        $root = dirname(__DIR__, 3);
        $example = $root . '/examples/minimal-http';
        $this->assertFileExists($example . '/vendor/autoload.php', 'Install example dependencies with composer --working-dir=examples/minimal-http install --no-dev.');
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new \RuntimeException('Cannot reserve example port.');
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        if ($address === false) {
            throw new \RuntimeException('Cannot obtain example address.');
        }

        $process = proc_open(
            [PHP_BINARY, '-S', $address, '-t', $example . '/public', $root . '/tests/Fixtures/Http/example-sapi.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $example,
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Cannot start example.');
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
            $this->assertTrue($ready);

            [$body, $headers] = self::request($address, '/health', 'GET', 200);
            $this->assertSame(['status' => 'ok'], json_decode($body, true, flags: JSON_THROW_ON_ERROR));
            $this->assertStringNotContainsString('x-example:', $headers);
            [$body, $headers] = self::request($address, '/hello/Ada%20Lovelace', 'GET', 200);
            $this->assertSame(['message' => 'Hello, Ada Lovelace', 'url' => '/hello/Ada%20Lovelace'], json_decode($body, true, flags: JSON_THROW_ON_ERROR));
            $this->assertStringContainsString('x-example: minimal-http', $headers);

            [$body, $headers] = self::request($address, '/hello/Ada', 'HEAD', 200);
            $this->assertSame('', $body);
            $this->assertStringContainsString('x-example: minimal-http', $headers);
            [$body, $headers] = self::request($address, '/health', 'POST', 405);
            $this->assertSame('Method Not Allowed', $body);
            $this->assertStringContainsString('allow: get, head', $headers);
            $this->assertSame('Not Found', self::request($address, '/missing', 'GET', 404)[0]);
            $this->assertSame('', self::request($address, '/missing', 'HEAD', 404)[0]);
            $this->assertSame('Internal Server Error', self::request($address, '/__test/failure', 'GET', 500)[0]);
            $this->assertSame('', self::request($address, '/__test/failure', 'HEAD', 500)[0]);
            $this->assertSame(['status' => 'ok'], json_decode(self::request($address, '/health', 'GET', 200)[0], true, flags: JSON_THROW_ON_ERROR));
        } finally {
            proc_terminate($process);
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($process);
        }
    }

    /**
     * @return array{string, string}
     */
    private static function request(string $address, string $path, string $method, int $status): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => "Host: localhost\r\nConnection: close\r\n",
            'ignore_errors' => true,
            'follow_location' => false,
            'timeout' => 3,
        ]]);
        $body = file_get_contents('http://' . $address . $path, context: $context);
        $headers = http_get_last_response_headers();
        if ($body === false || $headers === null || $headers === []) {
            throw new \RuntimeException('Missing example response.');
        }

        self::assertStringContainsString(' ' . $status . ' ', $headers[0]);

        return [$body, strtolower(implode("\n", $headers))];
    }
}
