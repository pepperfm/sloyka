<?php

declare(strict_types=1);

namespace Framework\Frontend;

use Closure;
use Framework\Core\Module;
use Framework\Core\Registration;
use InvalidArgumentException;

use function DI\autowire;
use function DI\value;

/** Опциональный frontend: декларация страниц не загружает build manifest. */
final readonly class FrontendModule implements Module
{
    public function __construct(private string $pages, private ViteConfig $vite)
    {
    }

    public function id(): string
    {
        return 'frontend';
    }

    /** @return list<string> */
    public function dependencies(): array
    {
        return ['routing'];
    }

    public function register(Registration $registration): void
    {
        if (!is_file($this->pages) || !is_readable($this->pages)) {
            throw new InvalidArgumentException('Pages file is not readable.');
        }
        $declare = (static fn (string $file): mixed => require $file)($this->pages);
        if (!$declare instanceof Closure) {
            throw new InvalidArgumentException('Pages file must return a Closure.');
        }
        $registry = new PageRegistry();
        try {
            $declare($registry);
        } finally {
            $registry->freeze();
        }

        $registration->metadata('pages', $registry->metadata());
        $registration->define(PageRegistry::class, value($registry), overridable: false);
        $registration->define(ViteConfig::class, value($this->vite), overridable: false);
        $registration->define(ViteResolver::class, autowire(), overridable: false);
        $registration->define(InertiaRenderer::class, autowire(), overridable: false);
        $registration->define(PageRedirect::class, autowire(), overridable: false);
    }
}
