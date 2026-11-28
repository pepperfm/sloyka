<?php

declare(strict_types=1);

namespace Framework\Spikes\Fixture;

use Framework\Spikes\Shared\Http\Effects;
use Framework\Spikes\Shared\Http\FixtureGraph;
use Framework\Spikes\Shared\Http\InputError;
use Framework\Spikes\Shared\Http\Policy;
use Framework\Spikes\Shared\Http\Routes;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;

final class Dispatcher
{
    public function handle(Request $request, Effects $effects, string $identity): Response
    {
        $effects->mark('global.in');

        try {
            Policy::resetRoutingMetadata($request);
            $context = Policy::context($request);
            if ($request->headers->has('X-Fixture-Global-Failure')) {
                throw new \RuntimeException('private fixture detail');
            }
            $container = FixtureGraph::build($identity, $effects);
            try {
                $attributes = (new UrlMatcher(Routes::build(), $context))->match($request->getPathInfo());
            } catch (ResourceNotFoundException) {
                return Policy::error(404)->prepare($request);
            } catch (MethodNotAllowedException $error) {
                return Policy::error(405, implode(', ', $error->getAllowedMethods()))->prepare($request);
            }
            $request->attributes->add($attributes);
            unset($attributes['_controller'], $attributes['_route'], $attributes['_query']);
            $request->attributes->set('_route_params', $attributes);
            $effects->enterRoute();
            try {
                if ($request->attributes->get('_route') === 'short') {
                    return (new Response('Forbidden', 403))->prepare($request);
                }
                if ($request->attributes->get('_route') === 'middleware.failure') {
                    throw new \RuntimeException('private fixture detail');
                }
                $handler = $request->attributes->get('_controller');
                if (is_array($handler) && is_string($handler[0] ?? null) && is_string($handler[1] ?? null)) {
                    $handler = [$container->get($handler[0]), $handler[1]];
                }
                if (!is_callable($handler)) {
                    throw new \LogicException('Invalid handler');
                }
                $reflector = new \ReflectionFunction(\Closure::fromCallable($handler));
                $arguments = [];
                foreach ($reflector->getParameters() as $parameter) {
                    $type = $parameter->getType();
                    $values = Policy::argument($request, $parameter->getName(), $type instanceof \ReflectionNamedType ? $type->getName() : null, $container);
                    if ($values === []) {
                        throw new \LogicException('Unresolved argument: '.$parameter->getName());
                    }
                    array_push($arguments, ...$values);
                }
                return Policy::normalize($handler(...$arguments), $effects)->prepare($request);
            } finally {
                $effects->leaveRoute();
            }
        } catch (InputError) {
            return Policy::error(400)->prepare($request);
        } catch (\Throwable) {
            return Policy::error(500)->prepare($request);
        } finally {
            $effects->mark('global.out');
            $effects->close();
        }
    }
}
