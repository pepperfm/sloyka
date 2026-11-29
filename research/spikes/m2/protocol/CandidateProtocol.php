<?php

declare(strict_types=1);

use PHPForge\Inertia\PageInput;
use PHPForge\Inertia\Protocol;
use PHPForge\Inertia\RequestContext;
use PHPForge\Inertia\Result\InertiaPageResult;
use PHPForge\Inertia\Result\VersionConflictResult;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Bridge к framework-neutral php-forge/inertia, с тем же full-page subset. */
final class CandidateProtocol
{
    /**
     * @param array<string, mixed> $props
     * @param array<string, string> $errors
     */
    public static function render(Request $request, string $component, array $props, array $errors, string $version): Response
    {
        // Partial/deferred/once/reset не входят в M2: отдаём полный page payload.
        $context = new RequestContext(
            $request->getMethod(),
            $request->getRequestUri(),
            $request->getSchemeAndHttpHost() . $request->getRequestUri(),
            [
                'X-Inertia' => $request->headers->get('X-Inertia', ''),
                'X-Inertia-Version' => $request->headers->get('X-Inertia-Version', ''),
            ],
        );
        $result = Protocol::create()->page($context, PageInput::create($component, $props, $version)->withErrors($errors));
        if ($result instanceof VersionConflictResult) {
            return new Response('', $result->statusCode(), $result->headers());
        }
        return PageDocument::render($result->page()->toArray(), $result instanceof InertiaPageResult, $result->headers());
    }
}
