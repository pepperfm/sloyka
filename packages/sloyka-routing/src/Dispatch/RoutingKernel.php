<?php

declare(strict_types=1);

namespace Sloyka\Routing\Dispatch;

use Sloyka\Routing\Routes\RouteCollectionFactory;
use Sloyka\Routing\Routes\RouteDefinition;
use Sloyka\Routing\Routes\RouteRegistry;
use Sloyka\Http\Errors\ErrorMapper;
use Sloyka\Http\Middleware\MiddlewarePipeline;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

/*
 * Matching seam перед единственным HttpKernel; место для around middleware.
 */
final readonly class RoutingKernel implements HttpKernelInterface
{
    private const array RESERVED_ATTRIBUTES = [
        '_controller', '_route', '_route_params', '_check_controller_is_allowed',
        '_format', '_locale', '_stateless', '_canonical_route', '_fragment',
    ];

    public function __construct(
        private RouteRegistry $registry,
        private HttpKernel $kernel,
        private ArgumentValueResolver $arguments,
        private MiddlewarePipeline $pipeline,
    ) {
    }

    public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
    {
        if ($type !== self::MAIN_REQUEST) {
            throw new \LogicException('Subrequests are not supported.');
        }

        foreach (self::RESERVED_ATTRIBUTES as $attribute) {
            $request->attributes->remove($attribute);
        }
        $context = new RequestContext()->fromRequest($request);
        $matcher = new UrlMatcher(RouteCollectionFactory::create($this->registry), $context);
        try {
            $match = $matcher->match($request->getPathInfo());
        } catch (ResourceNotFoundException) {
            return ErrorMapper::response(404);
        } catch (MethodNotAllowedException $error) {
            return ErrorMapper::response(405, $error->getAllowedMethods());
        }

        $name = $match['_route'] ?? null;
        if (!is_string($name)) {
            throw new \LogicException('Missing native route name.');
        }
        $route = $this->registry->get($name);
        unset($match['_route'], $match['_controller']);
        $parameters = [];
        foreach ($match as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                throw new \LogicException('Unexpected route parameter.');
            }
            $parameters[$key] = $value;
        }

        /* Доверенный snapshot, не произвольные Request attributes. */
        $this->arguments->enter($request, $parameters);
        try {
            self::applyMatch($request, $route, $parameters);

            return $this->pipeline->run($request, $route->middleware, function (Request $current) use ($route, $parameters, $type, $catch): Response {
                /* Metadata из match остаются источником истины после route middleware. */
                self::applyMatch($current, $route, $parameters);

                return $this->kernel->handle($current, $type, $catch);
            });
        } finally {
            $this->arguments->leave($request);
        }
    }

    /**
     * @param array<string, string> $parameters
     */
    private static function applyMatch(Request $request, RouteDefinition $route, array $parameters): void
    {
        foreach (self::RESERVED_ATTRIBUTES as $attribute) {
            $request->attributes->remove($attribute);
        }
        $request->attributes->add($parameters);
        $request->attributes->set('_route', $route->name);
        $request->attributes->set('_route_params', $parameters);
        $request->attributes->set('_controller', $route->handler);
    }
}
