<?php

declare(strict_types=1);

namespace Sloyka\Frontend\Pages;

use Sloyka\Frontend\Vite\ViteAssets;

final class PageDocument
{
    /**
     * @param array<string, mixed> $page
     */
    public static function json(array $page): string
    {
        return json_encode($page, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    public static function html(string $json, ViteAssets $assets): string
    {
        $tags = '';
        foreach ($assets->styles as $style) {
            $tags .= '<link rel="stylesheet" href="' . self::escape($style) . '">';
        }
        foreach ($assets->scripts as $script) {
            $tags .= '<script type="module" src="' . self::escape($script) . '"></script>';
        }
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . $tags . '</head><body><script type="application/json" data-page="app">' . $json
            . '</script><div id="app"></div></body></html>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
