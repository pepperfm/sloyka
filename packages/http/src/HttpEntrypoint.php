<?php

declare(strict_types=1);

namespace Framework\Http;

use Closure;
use Framework\Core\Application;
use LogicException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Throwable;

/** Владеет HTTP boundary; send выполняется только в SAPI entrypoint. */
final readonly class HttpEntrypoint
{
    /** @param list<Closure|string> $middleware */
    public function __construct(
        private HttpKernelInterface $kernel,
        private HostPolicy $hosts,
        private MiddlewarePipeline $pipeline,
        private array $middleware = [],
    ) {
    }

    public function handle(Request $request): Response
    {
        $method = 'GET';
        try {
            $method = $request->getRealMethod();
            $this->hosts->validate($request);
            // M1 не поддерживает HTTP method override и не меняет глобальные настройки Symfony.
            if ($request->headers->has('X-HTTP-METHOD-OVERRIDE') || $request->getMethod() !== $method) {
                throw new InputError('HTTP method override is not supported.');
            }

            // Подготовка ответа использует исходный HTTP method/protocol/transport, не изменяемый pipeline Request.
            $preparationRequest = clone $request;
            $response = $this->pipeline->run($request, $this->middleware, fn (Request $current): Response => $this->kernel->handle($current));
            if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
                throw new LogicException('Deferred responses are not supported.');
            }

            $preparationRequest->setRequestFormat($request->getRequestFormat(null));

            return $response->prepare($preparationRequest);
        } catch (Throwable $error) {
            $response = ErrorMapper::fromThrowable($error);
            // Error preparation не должна повторно разбирать некорректный method override.
            return $response->prepare(new Request(server: ['REQUEST_METHOD' => $method]));
        }
    }

    /** @param callable(): Application $bootstrap */
    public static function serve(callable $bootstrap): void
    {
        if (self::headersAlreadySent()) {
            throw new LogicException('HTTP entrypoint requires unsent headers.');
        }

        $method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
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
            $method = $request->getRealMethod();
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
            $response = ErrorMapper::response(500)->prepare(new Request(server: ['REQUEST_METHOD' => $method]));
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
}
