<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Самостоятельный минимальный Inertia subset. */
final class ThinProtocol
{
    /**
     * @param array<string, mixed> $props
     * @param array<string, string> $errors
     */
    public static function render(Request $request, string $component, array $props, array $errors, string $version): Response
    {
        $inertia = ValidationRequest::isInertia($request);
        $headers = ['Vary' => 'X-Inertia'];
        if ($inertia && $request->isMethod('GET') && $request->headers->get('X-Inertia-Version', '') !== $version) {
            return new Response('', 409, $headers + [
                'X-Inertia-Location' => $request->getSchemeAndHttpHost() . $request->getRequestUri(),
                'X-Inertia-Version' => $version,
            ]);
        }
        if ($inertia) {
            $headers['X-Inertia'] = 'true';
        }
        return PageDocument::render([
            'component' => $component,
            'props' => $props + ['errors' => (object) $errors],
            'url' => $request->getRequestUri(),
            'version' => $version,
        ], $inertia, $headers);
    }
}
