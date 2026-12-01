<?php

declare(strict_types=1);

namespace Sloyka\Frontend\Pages;

final readonly class PageFlash implements HasFlashDataContract
{
    /**
     * @var array<string, mixed>
     */
    public array $data;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(public ?PageResult $page = null, array $data = [])
    {
        $this->data = PropsSerializer::export($data);
    }

    /**
     * @param array<string, mixed>|string $key
     */
    public function flash(array|string $key, mixed $value = null): self
    {
        return new self($this->page, (is_array($key) ? $key : [$key => $value]) + $this->data);
    }

    public function back(string $fallback = '/'): PageNavigation
    {
        return new PageNavigation(fallback: $fallback, flash: $this->data);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function toRoute(string $name, array $parameters = []): PageNavigation
    {
        return new PageNavigation($name, $parameters, flash: $this->data);
    }
}
