<?php

declare(strict_types=1);

namespace Framework\Spikes\Fixture;

use Framework\Spikes\Shared\Http\Effects;
use Framework\Spikes\Shared\Http\FixtureGraph;
use Framework\Spikes\Shared\Http\InputError;
use Framework\Spikes\Shared\Http\Policy;
use Framework\Spikes\Shared\Http\Routes;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\EventListener\RouterListener;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

final class Dispatcher
{
    public function handle(Request $request, Effects $effects, string $identity): Response
    {
        try {
            $container = FixtureGraph::build($identity, $effects);
            $events = new EventDispatcher();
            $stack = new RequestStack();
            $context = new RequestContext();
            $events->addSubscriber(new RouterListener(new UrlMatcher(Routes::build(), $context), $stack, $context, debug: false));
            $events->addListener(KernelEvents::REQUEST, static function (RequestEvent $event) use ($effects): void {
                $effects->mark('global.in');
                Policy::resetRoutingMetadata($event->getRequest());
                Policy::checkHost($event->getRequest());
                if ($event->getRequest()->headers->has('X-Fixture-Global-Failure')) {
                    throw new \RuntimeException('private fixture detail');
                }
            }, 64);
            $events->addListener(KernelEvents::REQUEST, static function (RequestEvent $event) use ($effects): void {
                $effects->enterRoute();
                $route = $event->getRequest()->attributes->get('_route');
                if ($route === 'short') {
                    $event->setResponse(new Response('Forbidden', 403));
                } elseif ($route === 'middleware.failure') {
                    throw new \RuntimeException('private fixture detail');
                }
            }, 0);
            $events->addListener(KernelEvents::VIEW, static function (ViewEvent $event) use ($effects): void {
                $event->setResponse(Policy::normalize($event->getControllerResult(), $effects));
            });
            $events->addListener(KernelEvents::EXCEPTION, static function (ExceptionEvent $event): void {
                $error = $event->getThrowable();
                $status = $error instanceof InputError ? 400 : ($error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500);
                $response = Policy::error($status);
                if ($error instanceof HttpExceptionInterface && $status === 405) {
                    $response->headers->add($error->getHeaders());
                }
                $event->setResponse($response);
            });
            $kernel = new HttpKernel($events, new DiControllerResolver($container), $stack, new ArgumentResolver(argumentValueResolvers: [new FixtureValueResolver($container)]), handleAllThrowables: true);
            return $kernel->handle($request)->prepare($request);
        } catch (\Throwable) {
            return Policy::error(500)->prepare($request);
        } finally {
            $effects->leaveRoute();
            $effects->mark('global.out');
            $effects->close();
        }
    }
}
