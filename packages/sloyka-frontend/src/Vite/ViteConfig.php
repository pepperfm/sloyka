<?php

declare(strict_types=1);

namespace Sloyka\Frontend\Vite;

/*
 * Явный production build root или доверенный локальный dev origin.
 */
final readonly class ViteConfig
{
    public function __construct(
        public string $buildRoot,
        public string $entry = 'src/app.ts',
        public ?string $devOrigin = null,
    ) {
    }
}
