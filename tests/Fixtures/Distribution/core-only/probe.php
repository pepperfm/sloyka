<?php

declare(strict_types=1);

use Sloyka\Core\Application;
use Sloyka\Core\Composition\ModuleContract;
use Sloyka\Core\Composition\Registration;

use function DI\factory;
use function DI\get;
use function DI\value;

require __DIR__ . '/vendor/autoload.php';

final readonly class CoreConsumer
{
    public function __construct(public string $label)
    {
    }
}

final class CoreConsumerModule implements ModuleContract
{
    public function id(): string
    {
        return 'consumer';
    }

    /**
     * @return list<string>
     */
    public function dependencies(): array
    {
        return [];
    }

    public function register(Registration $registration): void
    {
        $registration->define('label', value('core'));
        $registration->define(\CoreConsumer::class, factory(static fn(): \CoreConsumer => new \CoreConsumer('core')));
        $registration->define('entrypoint', get(\CoreConsumer::class));
        $registration->metadata('entrypoint', ['id' => \CoreConsumer::class]);
    }
}

$builder = Application::configure(__DIR__)->with(new \CoreConsumerModule());
$snapshot = $builder->declare();
$app = $builder->build();
$entry = $app->get('entrypoint');
if (!$entry instanceof \CoreConsumer
    || $entry->label !== 'core'
    || $app->get(\CoreConsumer::class) !== $entry
    || $app->declarations() !== $snapshot
    || $snapshot->metadataFor('consumer', 'entrypoint') !== ['id' => \CoreConsumer::class]
) {
    throw new \RuntimeException('Core consumer contract failed.');
}

foreach (['Sloyka\Http\HttpModule', 'Sloyka\Routing\RoutingModule', 'Symfony\Component\HttpFoundation\Request', 'PHPUnit\Framework\TestCase', 'Doctrine\DBAL\Connection', 'Sloyka\Database\DatabaseModule'] as $class) {
    if (class_exists($class)) {
        throw new \RuntimeException('Unexpected optional class: ' . $class);
    }
}
$path = new \ReflectionClass(Application::class)->getFileName();
$vendor = realpath(__DIR__ . '/vendor');
if ($path === false || $vendor === false || !str_starts_with($path, $vendor . DIRECTORY_SEPARATOR)) {
    throw new \RuntimeException('Core was not loaded from the consumer vendor.');
}
echo "Core-only entrypoint, aliases, metadata and autoload PASS\n";
