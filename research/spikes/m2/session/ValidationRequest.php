<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\Request;

/** Ограниченный negotiation contract для обеих исследовательских проб. */
final class ValidationRequest
{
    public static function isInertia(Request $request): bool
    {
        return in_array(strtolower(trim($request->headers->get('X-Inertia') ?? '')), ['true', '1'], true);
    }

    public static function wantsJson(Request $request): bool
    {
        if (self::isInertia($request)) {
            return false;
        }

        // Только явно предпочитаемые JSON/HTML media types; wildcard — обычная форма.
        $accept = AcceptHeader::fromString(implode(',', $request->headers->all('Accept')));
        foreach ($accept->all() as $item) {
            if ($item->getQuality() <= 0) {
                continue;
            }
            switch (strtolower($item->getValue())) {
                case 'application/json':
                    return true;
                case 'text/html':
                case 'application/xhtml+xml':
                    return false;
            }
        }

        return false;
    }
}
