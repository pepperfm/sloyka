<?php

declare(strict_types=1);

namespace Framework\Spikes\Fixture;

use DI\Container;
use Framework\Spikes\Shared\Http\Policy;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

final readonly class FixtureValueResolver implements ValueResolverInterface
{
    public function __construct(private Container $container) {}

    /** @return iterable<mixed> */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        return Policy::argument($request, $argument->getName(), $argument->getType(), $this->container);
    }
}
