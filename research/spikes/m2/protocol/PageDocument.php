<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** Общая HTML/JSON граница обоих кандидатов. */
final class PageDocument
{
    /**
     * @param array<string, mixed> $page
     * @param array<string, string> $headers
     */
    public static function render(array $page, bool $inertia, array $headers): Response
    {
        $json = json_encode($page, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if ($inertia) {
            $response = JsonResponse::fromJsonString($json, 200, $headers);
        } else {
            $response = new Response('<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' . self::assets() . '</head><body><script type="application/json" data-page="app">' . $json . '</script><div id="app"></div></body></html>', 200, $headers);
            $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        }
        $response->setVary('Accept-Encoding', false);

        return $response;
    }

    private static function assets(): string
    {
        $raw = file_get_contents(__DIR__ . '/../frontend/public/build/.vite/manifest.json');
        if ($raw === false) {
            throw new RuntimeException('Missing build manifest');
        }
        $entry = json_decode($raw, true, flags: JSON_THROW_ON_ERROR)['src/app.ts'];
        $tags = '';
        foreach ($entry['css'] ?? [] as $css) {
            $tags .= '<link rel="stylesheet" href="/build/' . htmlspecialchars($css, ENT_QUOTES, 'UTF-8') . '">';
        }
        return $tags . '<script type="module" src="/build/' . htmlspecialchars($entry['file'], ENT_QUOTES, 'UTF-8') . '"></script>';
    }
}
