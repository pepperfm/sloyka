<?php

declare(strict_types=1);

namespace Framework\Routing;

use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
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
            $status = $event->getThrowable() instanceof InputError ? 400 : 500;
            $event->setResponse(new Response(Response::$statusTexts[$status], $status));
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
