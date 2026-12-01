<?php

declare(strict_types=1);

namespace Sloyka\Frontend;

final readonly class ViteAssets
{
    /**
     * @param list<string> $styles
     * @param list<string> $scripts
     */
    public function __construct(
        public string $version,
        public array $styles,
        public array $scripts,
    ) {
    }
}
