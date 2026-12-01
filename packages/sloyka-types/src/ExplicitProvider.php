<?php

declare(strict_types=1);

namespace Sloyka\Types;

use Sloyka\Frontend\PagePropsContract;
use Spatie\TypeScriptTransformer\Attributes\TypeScriptTypeAttributeContract;
use Spatie\TypeScriptTransformer\Data\TransformationContext;
use Spatie\TypeScriptTransformer\PhpNodes\PhpClassNode;
use Spatie\TypeScriptTransformer\Transformed\Transformed;
use Spatie\TypeScriptTransformer\TransformedProviders\TransformedProvider;

/*
 * Только явно экспортированные классы; имена задаются вне runtime DTO.
 */
final readonly class ExplicitProvider implements TransformedProvider
{
    /**
     * @param array<class-string, string> $types
     */
    public function __construct(private array $types)
    {
    }

    /**
     * @return list<Transformed>
     */
    public function provide(): array
    {
        $transformer = new DtoTransformer();
        $result = [];
        foreach ($this->types as $class => $name) {
            $reflection = new \ReflectionClass($class);
            if (
                $reflection->isEnum()
                || $reflection->isAbstract()
                || $reflection->isInternal()
                || $reflection->isAnonymous()
            ) {
                throw new \LogicException("Unsupported DTO: $class");
            }
            /* No attributes that can silently redefine the PHP shape. */
            foreach ($reflection->getAttributes() as $attribute) {
                if (
                    str_starts_with($attribute->getName(), 'Spatie\TypeScriptTransformer\\')
                    || is_a($attribute->getName(), TypeScriptTypeAttributeContract::class, true)
                ) {
                    throw new \LogicException("Unsupported transformer attribute: $class");
                }
            }
            $public = 0;
            foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
                if ($property->isStatic()) {
                    continue;
                }
                $public++;
                if (
                    is_subclass_of($class, PagePropsContract::class)
                    && in_array($property->getName(), ['errors', 'csrf'], true)
                ) {
                    throw new \LogicException("Reserved page property: $class::$" . $property->getName());
                }
                foreach ($property->getAttributes() as $attribute) {
                    if (
                        str_starts_with($attribute->getName(), 'Spatie\TypeScriptTransformer\\')
                        || is_a($attribute->getName(), TypeScriptTypeAttributeContract::class, true)
                    ) {
                        throw new \LogicException("Unsupported transformer attribute: $class::$" . $property->getName());
                    }
                }
            }
            if ($public === 0) {
                throw new \LogicException("Empty DTO unsupported: $class");
            }
            $type = $transformer->transform(PhpClassNode::fromClassString($class), new TransformationContext($name, []));
            if (
                !$type instanceof Transformed
                || $type->getName() !== $name
                || !$type->getNode() instanceof \Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptAlias
                || !$type->getNode()->identifier instanceof \Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptIdentifier
                || !$type->getNode()->type instanceof \Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptObject
            ) {
                throw new \LogicException("Untransformable DTO: $class");
            }
            $result[] = $type;
        }

        return $result;
    }
}
