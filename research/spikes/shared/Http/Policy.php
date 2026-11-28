<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Http;

use DI\Container;
use Framework\Spikes\Shared\Di\FixtureConfig;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RequestContext;

final class Policy
{
    public static function checkHost(Request $request): void
    {
        try {
            $host = $request->getHost();
        } catch (SuspiciousOperationException $error) {
            throw new InputError('Invalid host', previous: $error);
        }
        if ($host !== 'fixture.test') {
            throw new InputError('Untrusted host');
        }
    }

    public static function context(Request $request): RequestContext
    {
        self::checkHost($request);
        return (new RequestContext())->fromRequest($request);
    }

    // Main-request boundary: only this request's matcher may populate routing metadata.
    public static function resetRoutingMetadata(Request $request): void
    {
        foreach (['_controller', '_route', '_route_params', '_route_mapping', '_fixture_allow_id_resolver'] as $name) {
            $request->attributes->remove($name);
        }
    }

    /** @return list<mixed> */
    public static function argument(Request $request, string $name, ?string $type, Container $container): array
    {
        if ($type === Request::class) {
            return [$request];
        }

        $parameters = $request->attributes->get('_route_params', []);
        if (!is_array($parameters)) {
            throw new \LogicException('Invalid route metadata');
        }
        if (!str_starts_with($name, '_') && array_key_exists($name, $parameters)) {
            $raw = $parameters[$name];
            if ($type === 'string' && is_string($raw)) {
                return [$raw];
            }
            if ($type === 'int' && is_string($raw) && preg_match('/^-?[0-9]+$/D', $raw) === 1) {
                $value = filter_var($raw, FILTER_VALIDATE_INT);
                if ($value !== false) {
                    return [$value];
                }
            }
            throw new InputError('Invalid route parameter');
        }

        // Explicit fixture resolver, intentionally shadows the DI config.
        if ($type === FixtureConfig::class) {
            return [new FixtureConfig('resolver')];
        }

        // Deliberate competing resolver: a route parameter must win.
        if ($name === 'id' && $type === 'int' && ($parameters['_fixture_allow_id_resolver'] ?? false) === true) {
            return [999];
        }

        if ($type !== null && (class_exists($type) || interface_exists($type)) && $container->has($type)) {
            return [$container->get($type)];
        }

        return [];
    }

    public static function normalize(mixed $value, Effects $effects): Response
    {
        if ($value instanceof Response) {
            return $value;
        }
        $effects->mark('normalize');
        if ($value instanceof PageValue) {
            return new Response('page:'.$value->title);
        }
        throw new \LogicException('Unsupported result: private fixture detail');
    }

    public static function error(int $status, ?string $allow = null): Response
    {
        $body = match ($status) {
            400 => 'Bad Request',
            404 => 'Not Found',
            405 => 'Method Not Allowed',
            default => 'Internal Server Error',
        };
        return new Response($body, $status, $allow === null ? [] : ['Allow' => $allow]);
    }
}
