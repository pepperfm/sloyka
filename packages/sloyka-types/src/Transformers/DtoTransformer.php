<?php

declare(strict_types=1);

namespace Sloyka\Types\Transformers;

use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use Spatie\TypeScriptTransformer\Data\TransformationContext;
use Spatie\TypeScriptTransformer\PhpNodes\PhpClassNode;
use Spatie\TypeScriptTransformer\PhpNodes\PhpPropertyNode;
use Spatie\TypeScriptTransformer\Transformers\ClassTransformer;
use Spatie\TypeScriptTransformer\TypeResolvers\Data\ParsedClass;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptArray;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptBoolean;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptNode;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptNumber;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptProperty;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptReference;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptString;

/*
 * Ограничиваем upstream transformer доказанным wire-профилем, не компилируем PHPDoc сами.
 */
final class DtoTransformer extends ClassTransformer
{
    protected function shouldTransform(PhpClassNode $phpClassNode): bool
    {
        return true;
    }

    protected function createProperty(
        PhpClassNode $phpClassNode,
        PhpPropertyNode $phpPropertyNode,
        ?TypeNode $annotation,
        TransformationContext $context,
        ?ParsedClass $parsedClass = null,
    ): TypeScriptProperty {
        $reflection = $phpPropertyNode->reflection;
        $label = "$context->name::$" . $phpPropertyNode->getName();
        if (!$reflection instanceof \ReflectionProperty) {
            throw new \LogicException("Expected native reflection: $label");
        }
        $type = $reflection->getType();
        if (
            !$type instanceof \ReflectionNamedType
            || $type->allowsNull()
            || $reflection->isVirtual()
            || $reflection->hasHooks()
        ) {
            throw new \LogicException("Unsupported property: $label");
        }
        $native = $type->getName();
        $property = parent::createProperty($phpClassNode, $phpPropertyNode, $annotation, $context, $parsedClass);
        if ($property === null || $property->isOptional) {
            throw new \LogicException("Unsupported optional/hidden property: $label");
        }
        $node = $property->type;
        $valid = match ($native) {
            'string' => $annotation === null && $node instanceof TypeScriptString,
            'int' => $annotation === null && $node instanceof TypeScriptNumber,
            'bool' => $annotation === null && $node instanceof TypeScriptBoolean,
            'array' => self::supportedList($annotation, $node),
            default => !$type->isBuiltin() && $annotation === null && $node instanceof TypeScriptReference,
        };
        if (!$valid) {
            throw new \LogicException("Unsupported wire type: $label");
        }

        return $property;
    }

    private static function supportedList(?TypeNode $annotation, TypeScriptNode $node): bool
    {
        if (
            !$annotation instanceof GenericTypeNode
            || (string) $annotation->type !== 'list'
            || count($annotation->genericTypes) !== 1
            || !$annotation->genericTypes[0] instanceof IdentifierTypeNode
            || !$node instanceof TypeScriptArray
            || count($node->types) !== 1
        ) {
            return false;
        }
        $element = $node->types[0];

        return match ($annotation->genericTypes[0]->name) {
            'string' => $element instanceof TypeScriptString,
            'int' => $element instanceof TypeScriptNumber,
            'bool' => $element instanceof TypeScriptBoolean,
            default => $element instanceof TypeScriptReference,
        };
    }
}
