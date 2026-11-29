<?php

declare(strict_types=1);

namespace Framework\Http;

use Framework\Core\Application;
use LogicException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Throwable;

/** Владеет HTTP boundary; send выполняется только в SAPI entrypoint. */
final readonly class HttpEntrypoint
{
    public function __construct(private HttpKernelInterface $kernel, private HostPolicy $hosts)
    {
    }

    public function handle(Request $request): Response
    {
        try {
            $this->hosts->validate($request);
        } catch (SuspiciousOperationException) {
            return self::error(400)->prepare($request);
        }
        try {
            $response = $this->kernel->handle($request);
            if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
                throw new LogicException('Deferred responses are not supported.');
            }

            return $response->prepare($request);
        } catch (Throwable) {
            return self::error(500)->prepare($request);
        }
    }

    /** @param callable(): Application $bootstrap */
    public static function serve(callable $bootstrap): void
    {
        if (self::headersAlreadySent()) {
            throw new LogicException('HTTP entrypoint requires unsent headers.');
        }

        $request = null;
        $level = ob_get_level();
        $headers = headers_list();
        $status = http_response_code();
        $unexpectedOutput = false;
        // Не пропускаем данные наружу даже при ob_flush()/ob_end_flush().
        ob_start(static function (string $chunk) use (&$unexpectedOutput): string {
            $unexpectedOutput = $unexpectedOutput || $chunk !== '';

            return '';
        });

        try {
            $request = Request::createFromGlobals();
            $response = $bootstrap()->get(self::class)->handle($request);
            if (
                $unexpectedOutput
                || ob_get_level() !== $level + 1
                || ob_get_length() !== 0
                || headers_list() !== $headers
                || http_response_code() !== $status
                || self::headersAlreadySent()
            ) {
                throw new LogicException('Unexpected SAPI output or headers before response.');
            }
        } catch (Throwable) {
            if (!self::headersAlreadySent()) {
                header_remove();
            }
            $response = self::error(500);
            if ($request !== null) {
                try {
                    $response->prepare($request);
                } catch (Throwable) {
                    $response = self::error(500);
                }
            }
            if (($_SERVER['REQUEST_METHOD'] ?? null) === 'HEAD') {
                $response->setContent('');
            }
        } finally {
            while (ob_get_level() > $level) {
                if (!ob_end_clean()) {
                    break;
                }
            }
        }

        // Прямые send/header/flush, снятие защитного буфера и non-removable buffers
        // не поддерживаются: произвольный доверенный PHP не является sandbox.
        if (self::headersAlreadySent() || ob_get_level() !== $level) {
            throw new LogicException('Cannot safely send the HTTP response.');
        }

        $response->send(flush: false);
    }

    /**
     * Состояние SAPI может измениться во время bootstrap/handler.
     * @phpstan-impure
     */
    private static function headersAlreadySent(): bool
    {
        return headers_sent();
    }

    private static function error(int $status): Response
    {
        return new Response(Response::$statusTexts[$status] ?? 'Error', $status);
    }
}
