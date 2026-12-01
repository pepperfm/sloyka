<?php

declare(strict_types=1);

namespace Sloyka\Frontend;

use Sloyka\Http\RequestTransport;
use Sloyka\Http\ResultResolverContract;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class InertiaRenderer implements ResultResolverContract
{
    public function __construct(
        private PageRegistry $registry,
        private ViteResolver $vite,
        private RequestTransport $transport,
    ) {
    }

    public function resolve(Request $request, mixed $result): ?Response
    {
        if (!$result instanceof PageResult) {
            return null;
        }
        return $this->render($request, $result);
    }

    /**
     * @param array<string, string> $errors явные protocol props, не пользовательский export
     */
    public function render(Request $request, PageResult $result, array $errors = [], ?string $csrf = null): Response
    {
        $this->registry->assertPage($result);
        $request = $this->transport->original($request);
        $url = $request->getRequestUri();
        if (
            !str_starts_with($url, '/')
            || str_starts_with($url, '//')
            || preg_match('/[\\\\\x00-\x20\x7f]/', $url) === 1
        ) {
            throw new \LogicException('Unsafe page URL.');
        }
        $assets = $this->vite->resolve();
        $inertia = in_array(strtolower(trim($request->headers->get('X-Inertia') ?? '')), ['true', '1'], true);
        $headers = ['Vary' => 'X-Inertia', 'Cache-Control' => 'private, no-store'];
        if (
            $inertia
            && $request->isMethod('GET')
            && ($request->headers->get('X-Inertia-Version') ?? '') !== $assets->version
        ) {
            return new Response('', 409, $headers + [
                'X-Inertia-Location' => $request->getSchemeAndHttpHost() . $url,
                'X-Inertia-Version' => $assets->version,
            ]);
        }
        /* Full page fallback for partial/prefetch headers; no partial prop semantics. */
        $shared = ['errors' => (object) $errors];
        if ($csrf !== null) {
            $shared['csrf'] = $csrf;
        }
        $json = PageDocument::json([
            'component' => $result->component,
            'props' => (object) ($result->props + $shared),
            'url' => $url,
            'version' => $assets->version,
        ]);
        if ($inertia) {
            return JsonResponse::fromJsonString($json, 200, $headers + ['X-Inertia' => 'true']);
        }
        return new Response(PageDocument::html($json, $assets), 200, $headers + ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
