<?php

declare(strict_types=1);

namespace Sloyka\Routing\Url;

use Sloyka\Routing\Routes\RouteCollectionFactory;
use Sloyka\Routing\Routes\RouteRegistry;
use Sloyka\Http\Transport\HostPolicy;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator as NativeUrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

/*
 * Named URL из того же registry; абсолютный URL требует доверенного Host.
 */
final readonly class UrlGenerator
{
    public function __construct(private RouteRegistry $registry, private HostPolicy $hosts)
    {
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function generate(
        string $name,
        array $parameters = [],
        ?Request $request = null,
        UrlReference $referenceType = UrlReference::Path,
    ): string {
        if ($request === null && $referenceType === UrlReference::AbsoluteUrl) {
            throw new \LogicException('Absolute URL requires a validated request.');
        }
        $context = new RequestContext();
        if ($request !== null) {
            $this->hosts->validate($request);
            $context->fromRequest($request);
        }

        $collection = RouteCollectionFactory::create($this->registry);
        $nativeReferenceType = match ($referenceType) {
            UrlReference::Path => UrlGeneratorInterface::ABSOLUTE_PATH,
            UrlReference::AbsoluteUrl => UrlGeneratorInterface::ABSOLUTE_URL,
        };
        $url = new NativeUrlGenerator($collection, $context)->generate($name, $parameters, $nativeReferenceType);
        $route = $this->registry->get($name);
        $path = parse_url($url, PHP_URL_PATH);
        $base = $context->getBaseUrl();
        if (!is_string($path) || !str_starts_with($path, $base)) {
            throw new InvalidParameterException("Invalid generated path for route: $name");
        }

        /* Проверяем только именованный маршрут: пересечения разных маршрутов сохраняют declaration order. */
        $single = new RouteCollection();
        $single->add($name, RouteCollectionFactory::route($route));
        $matchingContext = (clone $context)->setMethod($route->method);
        try {
            new UrlMatcher($single, $matchingContext)->match(substr($path, strlen($base)));
        } catch (ResourceNotFoundException $error) {
            throw new InvalidParameterException("Generated path does not satisfy route: $name", previous: $error);
        }

        return $url;
    }
}
