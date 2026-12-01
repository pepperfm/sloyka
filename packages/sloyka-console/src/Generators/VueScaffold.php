<?php

declare(strict_types=1);

namespace Sloyka\Console\Generators;

final class VueScaffold
{
    /**
     * @return array{path: string, component: string}
     */
    public static function generate(ScaffoldWriter $writer, string $name): array
    {
        $parts = Name::segments($name, page: true);
        $title = $parts[array_key_last($parts)];
        $source = <<<VUE
            <template>
              <UApp>
                <UContainer class="py-8">
                  <h1 class="text-2xl font-semibold">{$title}</h1>
                </UContainer>
              </UApp>
            </template>
            VUE;
        $path = $writer->write(['resources', 'js', 'Pages'], $parts, '.vue', $source . "\n");

        return ['path' => $path, 'component' => implode('/', $parts)];
    }
}
