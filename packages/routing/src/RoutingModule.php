<?php

declare(strict_types=1);

namespace Framework\Routing;

use Closure;
use Framework\Core\Module;
use Framework\Core\Registration;
use InvalidArgumentException;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\HttpKernelInterface;

use function DI\autowire;
use function DI\factory;
use function DI\get;
use function DI\value;

/** Регистрирует маршруты один раз, до создания runtime-контейнера. */
final readonly class RoutingModule implements Module
{
    /** @param list<class-string<ValueResolverInterface>> $resolvers */
    public function __construct(private string $routes, private array $resolvers = [])
    {
    }

    public function id(): string
    {
        return 'routing';
    }

    /** @return list<string> */
    public function dependencies(): array
    {
        return ['http'];
    }

    public function register(Registration $registration): void
    {
        if (!is_file($this->routes) || !is_readable($this->routes)) {
            throw new InvalidArgumentException('Routes file is not readable.');
        }
        $declare = (static fn (string $file): mixed => require $file)($this->routes);
        if (!$declare instanceof Closure) {
            throw new InvalidArgumentException('Routes file must return a Closure.');
        }
        $router = new Router();
        try {
            $declare($router);
            $registry = $router->freeze();
        } finally {
            $router->close();
        }

        $registration->metadata('routes', $registry->metadata());
        $registration->define(RouteRegistry::class, value($registry), overridable: false);
        $resolvers = [];
        foreach ($this->resolvers as $resolver) {
            $resolvers[] = $resolver;
        }
        $registration->define(ArgumentValueResolver::class, factory(static function (ContainerInterface $container) use ($resolvers): ArgumentValueResolver {
            return new ArgumentValueResolver($container, $resolvers);
        }), overridable: false);
        $registration->define(ControllerResolver::class, autowire(), overridable: false);
        $registration->define(HttpKernel::class, factory([HttpKernelFactory::class, 'create']), overridable: false);
        $registration->define(RoutingKernel::class, autowire(), overridable: false);
        $registration->define(HttpKernelInterface::class, get(RoutingKernel::class), overridable: false);
        $registration->define(UrlGenerator::class, autowire(), overridable: false);
    }
}
