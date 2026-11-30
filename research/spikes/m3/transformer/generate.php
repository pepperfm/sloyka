<?php

declare(strict_types=1);

use M3\Probe\Additional;
use M3\Probe\Collision;
use M3\Probe\IndexProps;
use M3\Probe\Input;
use M3\Probe\MissingReference;
use M3\Probe\RawOverride;
use M3\Probe\TypeOverride;
use M3\Probe\State;
use M3\Probe\Task;
use M3\Probe\Unsupported;
use Spatie\TypeScriptTransformer\Actions\TransformTypesAction;
use Spatie\TypeScriptTransformer\Attributes\TypeScriptTypeAttributeContract;
use Spatie\TypeScriptTransformer\PhpNodes\PhpClassNode;
use Spatie\TypeScriptTransformer\Transformed\Transformed;
use Spatie\TypeScriptTransformer\TransformedProviders\TransformedProvider;
use Spatie\TypeScriptTransformer\Transformers\ClassTransformer;
use Spatie\TypeScriptTransformer\Transformers\EnumTransformer;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptAny;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptNode;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptRaw;
use Spatie\TypeScriptTransformer\TypeScriptNodes\TypeScriptUnknown;
use Spatie\TypeScriptTransformer\TypeScriptTransformer;
use Spatie\TypeScriptTransformer\TypeScriptTransformerConfigFactory;
use Spatie\TypeScriptTransformer\Writers\FlatModuleWriter;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/fixtures/Contracts.php';

/** Экспорт только явно переданных классов; без directory discovery. */
final class ExplicitProvider implements TransformedProvider
{
    /** @param list<class-string> $classes */
    public function __construct(private readonly array $classes)
    {
    }

    /** @return list<Transformed> */
    public function provide(): array
    {
        $transformers = [new EnumTransformer(), new class () extends ClassTransformer {
            protected function shouldTransform(PhpClassNode $phpClassNode): bool
            {
                return true;
            }
        }];
        $action = new TransformTypesAction();
        $result = [];
        $names = [];
        foreach ($this->classes as $class) {
            $reflection = new ReflectionClass($class);
            if ($reflection->getAttributes(TypeScriptTypeAttributeContract::class, ReflectionAttribute::IS_INSTANCEOF) !== []) {
                throw new LogicException('Unsupported type override: ' . $class);
            }
            foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
                if ($property->getAttributes(TypeScriptTypeAttributeContract::class, ReflectionAttribute::IS_INSTANCEOF) !== []) {
                    throw new LogicException('Unsupported type override: ' . $class . '::$' . $property->getName());
                }
            }
            $type = $action->transformClassNode($transformers, PhpClassNode::fromClassString($class));
            if ($type === null) {
                throw new LogicException('Untransformable class: ' . $class);
            }
            $name = $type->getName();
            if ($name === null || isset($names[$name])) {
                throw new LogicException('Duplicate or unnamed type: ' . $class);
            }
            $names[$name] = true;
            $result[] = $type;
        }
        return $result;
    }
}

/** @return list<class-string> */
function wireClasses(string $root, string $snapshot): array
{
    require_once $root . '/packages/frontend/src/PageProps.php';
    require_once $root . '/examples/tasks/src/TaskData.php';
    require_once $root . '/examples/tasks/src/CreateTaskInput.php';
    require_once $root . '/research/spikes/m3/contracts/WireContracts.php';

    $json = file_get_contents($snapshot);
    if ($json === false) {
        throw new LogicException('Missing cold snapshot.');
    }
    $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($data) || !is_array($data['pages'] ?? null)) {
        throw new LogicException('Invalid cold page snapshot.');
    }
    $classes = [Example\Tasks\TaskData::class, Example\Tasks\CreateTaskInput::class];
    $pages = [];
    foreach ($data['pages'] as $page) {
        if (!is_array($page) || !is_string($page['component'] ?? null)
            || !is_string($page['propsClass'] ?? null)
            || !is_subclass_of($page['propsClass'], Framework\Frontend\PageProps::class)
            || isset($pages[$page['component']])
        ) {
            throw new LogicException('Invalid typed page declaration.');
        }
        $pages[$page['component']] = $page['propsClass'];
        $classes[] = $page['propsClass'];
    }
    if (array_keys($pages) !== ['Tasks/Index', 'Tasks/Show']) {
        throw new LogicException('Unexpected cold pages.');
    }

    // Negative wire fixtures are explicit additions, not page metadata.
    return [...$classes, M3\Probe\Mismatched::class, M3\Probe\DocMismatch::class];
}

$output = $argv[1] ?? throw new InvalidArgumentException('Provide an existing output directory.');
$classes = [Task::class, IndexProps::class, Input::class, State::class, Additional::class];
$mode = $argv[2] ?? 'valid';
$classes = match ($mode) {
    'valid' => $classes,
    'unknown' => [...$classes, Unsupported::class],
    'raw' => [...$classes, RawOverride::class],
    'override' => [...$classes, TypeOverride::class],
    'reference' => [...$classes, MissingReference::class],
    'collision' => [...$classes, Collision::class],
    'wire' => wireClasses($argv[3] ?? throw new InvalidArgumentException('Provide source root.'), $argv[4] ?? throw new InvalidArgumentException('Provide cold snapshot.')),

    default => throw new InvalidArgumentException('Unknown fixture mode.'),
};
$config = TypeScriptTransformerConfigFactory::create()
    ->provider(new ExplicitProvider($classes))
    ->writer(new FlatModuleWriter($mode === 'wire' ? 'wire-contracts.ts' : 'contracts.ts'))
    ->outputDirectory($output)
    ->withoutManifest()
    ->providedVisitorHook(static function (TypeScriptNode $node): void {
        if ($node instanceof TypeScriptUnknown || $node instanceof TypeScriptAny || $node instanceof TypeScriptRaw) {
            throw new LogicException('Unsupported TypeScript node: ' . $node::class);
        }
    });
$transformer = TypeScriptTransformer::create($config);
[$types] = $transformer->resolveState();
foreach ($types as $type) {
    if ($type->getMissingReferences() !== []) {
        throw new LogicException('Unresolved reference in ' . $type->getName());
    }
}
$transformer->outputTransformed($types);
