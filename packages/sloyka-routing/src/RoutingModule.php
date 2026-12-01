<?php

declare(strict_types=1);

namespace Sloyka\Routing;

use Sloyka\Routing\Dispatch\ArgumentValueResolver;
use Sloyka\Routing\Dispatch\ControllerResolver;
use Sloyka\Routing\Dispatch\HttpKernelFactory;
use Sloyka\Routing\Dispatch\RoutingKernel;
use Sloyka\Routing\Routes\RouteRegistry;
use Sloyka\Routing\Url\UrlGenerator;
use Sloyka\Core\Composition\ModuleContract;
use Sloyka\Core\Composition\Registration;
use Sloyka\Http\Diagnostics\DiagnosticPolicy;
use Sloyka\Http\Transport\RequestTransport;
use Sloyka\Http\Response\ResultResolverContract;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\HttpKernelInterface;

use function DI\autowire;
use function DI\factory;
use function DI\get;
use function DI\value;

/*
 * Регистрирует маршруты один раз, до создания runtime-контейнера.
 */
final readonly class RoutingModule implements ModuleContract
{
    /**
     * @param list<class-string<ValueResolverInterface>> $resolvers
     * @param class-string<ResultResolverContract>|null $resultResolver
     */
    public function __construct(
        private string $routes,
        private array $resolvers = [],
        private ?string $resultResolver = null,
    ) {
    }

    public function id(): string
    {
        return 'routing';
    }

    /**
     * @return list<string>
     */
    public function dependencies(): array
    {
        return ['http'];
    }

    public function register(Registration $registration): void
    {
        if (!is_file($this->routes) || !is_readable($this->routes)) {
            throw new \InvalidArgumentException('Routes file is not readable.');
        }
        $declare = (static fn(string $file): mixed => require $file)($this->routes);
        if (!$declare instanceof \Closure) {
            throw new \InvalidArgumentException('Routes file must return a Closure.');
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
        $registration->define(ArgumentValueResolver::class, factory(static fn(ContainerInterface $container): ArgumentValueResolver => new ArgumentValueResolver($container, $resolvers)), overridable: false);
        $registration->define(ControllerResolver::class, autowire(), overridable: false);
        $resultResolver = $this->resultResolver;
        $registration->metadata('resultResolver', $resultResolver === null ? [] : ['class' => $resultResolver]);
        $registration->define(HttpKernel::class, factory(static fn(
            ControllerResolver $controllers,
            ArgumentValueResolver $arguments,
            RequestStack $stack,
            ContainerInterface $container,
            DiagnosticPolicy $diagnostics,
            RequestTransport $transport,
        ): HttpKernel => HttpKernelFactory::create($controllers, $arguments, $stack, $container, $resultResolver, $diagnostics, $transport)), overridable: false);
        $registration->define(RoutingKernel::class, autowire(), overridable: false);
        $registration->define(HttpKernelInterface::class, get(RoutingKernel::class), overridable: false);
        $registration->define(UrlGenerator::class, autowire(), overridable: false);
    }
}
