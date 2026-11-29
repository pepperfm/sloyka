<?php

declare(strict_types=1);

namespace Framework\Routing;

use Framework\Http\ErrorMapper;
use Framework\Http\ResultResolver;
use LogicException;
use Psr\Container\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\KernelEvents;

/** Один нативный kernel; matching выполняется до него. */
final class HttpKernelFactory
{
    /** @param class-string<ResultResolver>|null $resultResolver */
    public static function create(
        ControllerResolver $controllers,
        ArgumentValueResolver $arguments,
        RequestStack $stack,
        ContainerInterface $container,
        ?string $resultResolver = null,
    ): HttpKernel {
        $events = new EventDispatcher();
        $events->addListener(KernelEvents::EXCEPTION, static function (ExceptionEvent $event): void {
            $event->setResponse(ErrorMapper::fromThrowable($event->getThrowable()));
        });

        if ($resultResolver !== null) {
            $events->addListener(KernelEvents::VIEW, static function (ViewEvent $event) use ($container, $resultResolver): void {
                $resolver = $container->get($resultResolver);
                if (!$resolver instanceof ResultResolver) {
                    throw new LogicException('Invalid result resolver.');
                }
                $response = $resolver->resolve($event->getRequest(), $event->getControllerResult());
                if ($response !== null) {
                    $event->setResponse($response);
                }
            });
        }

        return new HttpKernel(
            $events,
            $controllers,
            $stack,
            new ArgumentResolver(argumentValueResolvers: [$arguments]),
            handleAllThrowables: true,
        );
    }
}
