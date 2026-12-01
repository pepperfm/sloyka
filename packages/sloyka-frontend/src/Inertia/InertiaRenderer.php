<?php

declare(strict_types=1);

namespace Sloyka\Frontend\Inertia;

use Sloyka\Frontend\Page;
use Sloyka\Frontend\Pages\PageDocument;
use Sloyka\Frontend\Pages\PageFlash;
use Sloyka\Frontend\Pages\PageNavigation;
use Sloyka\Frontend\Pages\PageRedirect;
use Sloyka\Frontend\Pages\PageRegistry;
use Sloyka\Frontend\Pages\PageResult;
use Sloyka\Frontend\Pages\PropsSerializer;
use Sloyka\Frontend\Vite\ViteResolver;
use Sloyka\Http\Flash\FlashData;
use Sloyka\Http\Flash\FlashScope;
use Sloyka\Http\Transport\RequestTransport;
use Sloyka\Http\Response\ResultResolverContract;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class InertiaRenderer implements ResultResolverContract
{
    public function __construct(
        private PageRegistry $registry,
        private ViteResolver $vite,
        private RequestTransport $transport,
        private ?PageRedirect $redirect = null,
        private ?FlashData $flashData = null,
    ) {
    }

    public function resolve(Request $request, mixed $result): ?Response
    {
        if ($result instanceof PageNavigation) {
            $redirect = $this->redirect ?? throw new \LogicException('Page redirects are not configured.');
            $response = $result->route === null
                ? $redirect->back($this->transport->original($request), $result->fallback)
                : $redirect->toRoute($result->route, $result->parameters);
            $flash = $result->flash + FlashScope::data($request);
            if ($flash !== []) {
                $store = $this->flashData ?? throw new \LogicException('Redirect flash is not configured.');
                $store->queue($request, $response, PropsSerializer::export($flash));
            }

            return $response;
        }
        if ($result instanceof PageFlash) {
            $page = $result->page ?? throw new \LogicException('Select a page or a redirect for flash data.');

            return $this->render($request, $page, flash: $result->data);
        }

        return $result instanceof PageResult ? $this->render($request, $result) : null;
    }

    /**
     * @param array<string, string> $errors явные protocol props, не пользовательский export
     * @param array<string, mixed> $flash
     */
    public function render(
        Request $request,
        PageResult $result,
        array $errors = [],
        ?string $csrf = null,
        array $flash = []
    ): Response {
        $this->registry->assertPage($result);
        $original = $this->transport->original($request);
        $url = $original->getRequestUri();
        if (
            !str_starts_with($url, '/')
            || str_starts_with($url, '//')
            || preg_match('/[\\\\\x00-\x20\x7f]/', $url) === 1
        ) {
            throw new \LogicException('Unsafe page URL.');
        }
        $assets = $this->vite->resolve();
        $inertia = ($original->headers->get('X-Inertia') ?? '')
            |> trim(...)
            |> strtolower(...)
            |> (fn($x) => in_array($x, ['true', '1'], true));
        $headers = ['Vary' => 'X-Inertia', 'Cache-Control' => 'private, no-store'];
        if (
            $inertia
            && $original->isMethod('GET')
            && ($original->headers->get('X-Inertia-Version') ?? '') !== $assets->version
        ) {
            return new Response('', 409, $headers + [
                'X-Inertia-Location' => $original->getSchemeAndHttpHost() . $url,
                'X-Inertia-Version' => $assets->version,
            ]);
        }
        /* Full page fallback for partial/prefetch headers; no partial prop semantics. */
        $shared = ['errors' => (object) $errors];
        if ($csrf !== null) {
            $shared['csrf'] = $csrf;
        }
        $stored = $this->flashData?->peek($request, $original);
        $data = PropsSerializer::export($flash + FlashScope::data($request)) + ($stored['data'] ?? []);
        $json = PageDocument::json([
            'component' => $result->component,
            'props' => (object) ($result->props + $shared),
            'url' => $url,
            'version' => $assets->version,
        ] + ($data === [] ? [] : ['flash' => (object) $data]));
        $response = $inertia
            ? JsonResponse::fromJsonString($json, 200, $headers + ['X-Inertia' => 'true'])
            : new Response(
                PageDocument::html($json, $assets),
                200,
                $headers + ['Content-Type' => 'text/html; charset=UTF-8']
            );
        if ($stored !== null) {
            $this->flashData->delivered($request, $response, $stored);
        }

        return $response;
    }
}
