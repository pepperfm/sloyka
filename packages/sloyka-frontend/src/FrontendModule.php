<?php

declare(strict_types=1);

namespace Sloyka\Frontend;

use Sloyka\Frontend\Inertia\InertiaRenderer;
use Sloyka\Frontend\Pages\PageRedirect;
use Sloyka\Frontend\Pages\PageRegistry;
use Sloyka\Frontend\Vite\ViteConfig;
use Sloyka\Frontend\Vite\ViteResolver;
use Sloyka\Core\Composition\ModuleContract;
use Sloyka\Core\Composition\Registration;
use Sloyka\Http\Flash\FlashData;

use function DI\autowire;
use function DI\get;
use function DI\value;

/*
 * Опциональный frontend: декларация страниц не загружает build manifest.
 */
final readonly class FrontendModule implements ModuleContract
{
    public function __construct(private string $pages, private ViteConfig $vite)
    {
    }

    public function id(): string
    {
        return 'frontend';
    }

    /**
     * @return list<string>
     */
    public function dependencies(): array
    {
        return ['routing'];
    }

    public function register(Registration $registration): void
    {
        if (!is_file($this->pages) || !is_readable($this->pages)) {
            throw new \InvalidArgumentException('Pages file is not readable.');
        }
        $declare = (static fn(string $file): mixed => require $file)($this->pages);
        if (!$declare instanceof \Closure) {
            throw new \InvalidArgumentException('Pages file must return a Closure.');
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
        get(FlashData::class)
            |> (fn($x) => autowire()
                ->constructorParameter('redirect', get(PageRedirect::class))
                ->constructorParameter('flashData', $x))
            |> (fn($x) => $registration->define(InertiaRenderer::class, $x, false));
        $registration->define(PageRedirect::class, autowire(), overridable: false);
    }
}
