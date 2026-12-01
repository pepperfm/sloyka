<?php

declare(strict_types=1);

namespace Sloyka\Routing\Dispatch;

use Sloyka\Http\Errors\InputError;
use Sloyka\Http\Request as SloykaRequest;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/*
 * Приоритет: Request, текущий match, явные resolvers, DI, default.
 */
final class ArgumentValueResolver implements ValueResolverInterface
{
    /**
     * @var \WeakMap<Request, array<string, string>>
     */
    private \WeakMap $matches;

    /**
     * @param list<class-string<ValueResolverInterface>> $resolvers
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly array $resolvers
    ) {
        $this->matches = new \WeakMap();
        if (count($resolvers) !== count(array_unique($resolvers))) {
            throw new \LogicException('Duplicate argument resolver.');
        }
    }

    /**
     * @internal
     *
     * @param array<string, string> $parameters
     */
    public function enter(Request $request, array $parameters): void
    {
        $this->matches[$request] = $parameters;
    }

    /**
     * @internal
     */
    public function leave(Request $request): void
    {
        unset($this->matches[$request]);
    }

    /**
     * @return list<mixed>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $type = $argument->getType();
        if (
            $argument->isVariadic()
            || $type === null
            || str_contains($type, '|')
            || str_contains($type, '&')
        ) {
            throw new \LogicException('Unsupported handler argument: ' . $argument->getName());
        }
        if ($type === Request::class) {
            return [$request];
        }
        if ($type === SloykaRequest::class) {
            return [new SloykaRequest($request)];
        }
        if (
            is_a($type, Request::class, true)
            || in_array($type, ['DI\Container', 'DI\FactoryInterface', 'Invoker\InvokerInterface', ContainerInterface::class], true)
        ) {
            throw new \LogicException('Unsupported infrastructure argument.');
        }
        if (
            !in_array($type, ['string', 'int', 'bool', 'float', 'array'], true)
            && !class_exists($type)
            && !interface_exists($type)
        ) {
            throw new \LogicException('Unsupported handler argument type.');
        }

        $parameters = $this->matches[$request] ?? throw new \LogicException('No matched route context.');
        $name = $argument->getName();
        if (array_key_exists($name, $parameters)) {
            return [self::convert($parameters[$name], $type)];
        }

        $values = [];
        foreach ($this->resolvers as $id) {
            $resolver = $this->container->get($id);
            if (!$resolver instanceof ValueResolverInterface || $resolver === $this) {
                throw new \LogicException('Invalid explicit argument resolver.');
            }
            foreach ($resolver->resolve($request, $argument) as $value) {
                $values[] = $value;
                if (count($values) > 1) {
                    throw new \LogicException("Ambiguous argument resolver: $name");
                }
            }
        }
        if ($values !== []) {
            self::assertValue($values[0], $type, $argument->isNullable());

            return $values;
        }
        if (class_exists($type) || interface_exists($type)) {
            if ($this->container->has($type)) {
                $service = $this->container->get($type);
                self::assertValue($service, $type, false);

                return [$service];
            }
        }
        if ($argument->hasDefaultValue()) {
            $default = $argument->getDefaultValue();
            self::assertValue($default, $type, $argument->isNullable());

            return [$default];
        }

        return [];
    }

    private static function convert(string $value, string $type): int|string
    {
        if ($type === 'string') {
            return $value;
        }
        if ($type !== 'int') {
            throw new \LogicException('Route parameters support string and int only.');
        }
        if (
            preg_match('/^-?(?:0|[1-9][0-9]*)$/D', $value) !== 1
            || ($int = filter_var($value, FILTER_VALIDATE_INT)) === false
        ) {
            throw new InputError('Invalid integer route parameter.');
        }

        return $int;
    }

    private static function assertValue(mixed $value, string $type, bool $nullable): void
    {
        $valid = match ($type) {
            'string' => is_string($value),
            'int' => is_int($value),
            'bool' => is_bool($value),
            'float' => is_float($value),
            'array' => is_array($value),
            default => $value instanceof $type,
        };
        if (!$valid && !($nullable && $value === null)) {
            throw new \LogicException('Unsupported or invalid resolved argument.');
        }
    }
}
