<?php

declare(strict_types=1);

namespace Framework\Routing;

use LogicException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

/** Matching seam перед единственным HttpKernel; место для around middleware. */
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
    ) {
    }

    public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
    {
        if ($type !== self::MAIN_REQUEST) {
            throw new LogicException('Subrequests are not supported.');
        }

        foreach (self::RESERVED_ATTRIBUTES as $attribute) {
            $request->attributes->remove($attribute);
        }
        $context = (new RequestContext())->fromRequest($request);
        $matcher = new UrlMatcher(RouteCollectionFactory::create($this->registry), $context);
        try {
            $match = $matcher->match($request->getPathInfo());
        } catch (ResourceNotFoundException) {
            return new Response('Not Found', 404);
        } catch (MethodNotAllowedException $error) {
            $allowed = $error->getAllowedMethods();
            if (in_array('GET', $allowed, true) && !in_array('HEAD', $allowed, true)) {
                $allowed[] = 'HEAD';
            }

            return new Response('Method Not Allowed', 405, ['Allow' => implode(', ', $allowed)]);
        }

        $name = $match['_route'] ?? null;
        if (!is_string($name)) {
            throw new LogicException('Missing native route name.');
        }
        $route = $this->registry->get($name);
        if ($route->middleware !== []) {
            throw new LogicException('Route middleware is not implemented yet.');
        }
        unset($match['_route'], $match['_controller']);
        $parameters = [];
        foreach ($match as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                throw new LogicException('Unexpected route parameter.');
            }
            $parameters[$key] = $value;
        }

        // Доверенный snapshot, не произвольные Request attributes.
        $this->arguments->enter($request, $parameters);
        try {
            $request->attributes->add($parameters);
            $request->attributes->set('_route', $name);
            $request->attributes->set('_route_params', $parameters);
            $request->attributes->set('_controller', $route->handler);

            return $this->kernel->handle($request, $type, $catch);
        } finally {
            $this->arguments->leave($request);
        }
    }
}
