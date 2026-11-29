<?php

declare(strict_types=1);

namespace Framework\Routing;

use Framework\Http\ErrorMapper;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\KernelEvents;

/** Один нативный kernel; matching выполняется до него. */
final class HttpKernelFactory
{
    public static function create(ControllerResolver $controllers, ArgumentValueResolver $arguments, RequestStack $stack): HttpKernel
    {
        $events = new EventDispatcher();
        $events->addListener(KernelEvents::EXCEPTION, static function (ExceptionEvent $event): void {
            $event->setResponse(ErrorMapper::fromThrowable($event->getThrowable()));
        });

        return new HttpKernel(
            $events,
            $controllers,
            $stack,
            new ArgumentResolver(argumentValueResolvers: [$arguments]),
            handleAllThrowables: true,
        );
    }
}
