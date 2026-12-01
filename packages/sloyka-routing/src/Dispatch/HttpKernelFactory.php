<?php

declare(strict_types=1);

namespace Sloyka\Routing\Dispatch;

use Sloyka\Http\Diagnostics\DiagnosticPolicy;
use Sloyka\Http\Transport\RequestTransport;
use Sloyka\Http\Response\ResultResolverContract;
use Psr\Container\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\KernelEvents;

/*
 * Один нативный kernel; matching выполняется до него.
 */
final class HttpKernelFactory
{
    /**
     * @param class-string<ResultResolverContract>|null $resultResolver
     */
    public static function create(
        ControllerResolver $controllers,
        ArgumentValueResolver $arguments,
        RequestStack $stack,
        ContainerInterface $container,
        ?string $resultResolver = null,
        DiagnosticPolicy $diagnostics = new DiagnosticPolicy(),
        ?RequestTransport $transport = null,
    ): HttpKernel {
        $events = new EventDispatcher();
        $events->addListener(KernelEvents::EXCEPTION, static function (ExceptionEvent $event) use ($diagnostics, $transport): void {
            try {
                $original = $transport?->original($event->getRequest());
            } catch (\Throwable) {
                $original = null;
            }
            $event->setResponse($diagnostics->response($event->getThrowable(), $original));
        });

        if ($resultResolver !== null) {
            $events->addListener(KernelEvents::VIEW, static function (ViewEvent $event) use ($container, $resultResolver): void {
                $resolver = $container->get($resultResolver);
                if (!$resolver instanceof ResultResolverContract) {
                    throw new \LogicException('Invalid result resolver.');
                }
                $response = $resolver->resolve($event->getRequest(), $event->getControllerResult());
                if ($response !== null) {
                    $event->setResponse($response);
                }
            });
        }

        return new HttpKernel(
            dispatcher: $events,
            resolver: $controllers,
            requestStack: $stack,
            argumentResolver: new ArgumentResolver(argumentValueResolvers: [$arguments]),
            handleAllThrowables: true,
        );
    }
}
