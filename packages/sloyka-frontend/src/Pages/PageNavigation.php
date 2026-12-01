<?php

declare(strict_types=1);

namespace Sloyka\Frontend\Pages;

final readonly class PageNavigation implements HasFlashDataContract
{
    /**
     * @var array<string, mixed>
     */
    public array $flash;

    /**
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $flash
     */
    public function __construct(
        public ?string $route = null,
        public array $parameters = [],
        public string $fallback = '/',
        array $flash = [],
    ) {
        $this->flash = PropsSerializer::export($flash);
    }

    /**
     * @param array<string, mixed>|string $key
     */
    public function flash(array|string $key, mixed $value = null): self
    {
        return new self(
            $this->route,
            $this->parameters,
            $this->fallback,
            (is_array($key) ? $key : [$key => $value]) + $this->flash
        );
    }
}
