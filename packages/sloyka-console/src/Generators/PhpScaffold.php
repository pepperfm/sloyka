<?php

declare(strict_types=1);

namespace Sloyka\Console\Generators;

/*
 * No ORM, repository interface or dependency is implied by a class name.
 */
final class PhpScaffold
{
    /**
     * @return array<string, non-empty-list<string>>
     */
    public static function kinds(): array
    {
        return [
            'controller' => ['Http', 'Controllers'],
            'middleware' => ['Http', 'Middleware'],
            'model' => ['Models'],
            'service' => ['Services'],
            'repository' => ['Repositories'],
            'dto' => ['DTO'],
        ];
    }

    public static function generate(ScaffoldWriter $writer, string $kind, string $name): string
    {
        $base = self::kinds()[$kind] ?? throw new \InvalidArgumentException('Unknown generator kind.');
        $parts = Name::segments($name);
        $class = $parts[array_key_last($parts)];
        $namespace = implode('\\', ['App', ...$base, ...array_slice($parts, 0, -1)]);
        $declaration = match ($kind) {
            'middleware' => "final class $class implements \\Sloyka\\Http\\Middleware\\MiddlewareContract",
            'dto' => "final readonly class $class",
            default => "final class $class",
        };
        $body = match ($kind) {
            'controller' => <<<'PHP'
                    public function __invoke(): \Symfony\Component\HttpFoundation\Response
                    {
                        return new \Symfony\Component\HttpFoundation\Response('');
                    }
                PHP,
            'middleware' => <<<'PHP'
                    /**
                     * @param \Closure(\Symfony\Component\HttpFoundation\Request): \Symfony\Component\HttpFoundation\Response $next
                     */
                    public function handle(\Symfony\Component\HttpFoundation\Request $request, \Closure $next): \Symfony\Component\HttpFoundation\Response
                    {
                        return $next($request);
                    }
                PHP,
            default => '',
        };
        $source = "<?php\n\ndeclare(strict_types=1);\n\nnamespace " . $namespace . ";\n\n"
            . $declaration . "\n{\n" . ($body === '' ? '' : $body . "\n") . "}\n";
        if (token_get_all($source, TOKEN_PARSE) === []) {
            throw new \RuntimeException('Generated PHP source is empty.');
        }

        return $writer->write(['app', ...$base], $parts, '.php', $source);
    }
}
