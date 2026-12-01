<?php

declare(strict_types=1);

namespace Sloyka\Tests\Unit\Tooling;

use PHPUnit\Framework\TestCase;
use Sloyka\Tooling\Style\BlockCommentsFixer;
use Sloyka\Tooling\Style\GlobalScriptClassesFixer;

require_once dirname(__DIR__, 3) . '/tooling/php-style/BlockCommentsFixer.php';
require_once dirname(__DIR__, 3) . '/tooling/php-style/GlobalScriptClassesFixer.php';

final class PhpStyleTest extends TestCase
{
    public function testBlockCommentsPreserveAnnotationsAndExecutableSyntax(): void
    {
        $source = <<<'PHP'
            #!/usr/bin/env php
            <?php
            /** A plain description. */
            final class Fixture {
                /** @internal */
                public function run(): void {
                    // plain line
                    # hash comment
                    /** @var list<string> $items */
                    $items = ['// literal', '# literal', '/** literal */'];
                    // @phpstan-ignore-next-line
                    $value = $unknown;
                    // contains */ and cannot safely become a block
                    echo $value;
                }
            }
            PHP;
        $fixer = new BlockCommentsFixer();
        $result = $fixer->fix($source);

        $this->assertStringStartsWith("#!/usr/bin/env php\n", $result);
        $this->assertStringContainsString('/* A plain description. */', $result);
        $this->assertStringContainsString('/* plain line */', $result);
        $this->assertStringContainsString('/* hash comment */', $result);
        $this->assertStringContainsString("/**\n     * @internal\n     */", $result);
        $this->assertStringContainsString("/**\n         * @var list<string> \$items\n         */", $result);
        $this->assertStringContainsString("['// literal', '# literal', '/** literal */']", $result);
        $this->assertStringContainsString('// @phpstan-ignore-next-line', $result);
        $this->assertStringContainsString('// contains */ and cannot safely become a block', $result);
        $this->assertSame($result, $fixer->fix($result));
        $this->assertNotEmpty(token_get_all($result, TOKEN_PARSE));
    }

    public function testGlobalScriptClassesPreserveImportsAndNonClassNames(): void
    {
        $source = <<<'PHP'
            <?php
            use Vendor\Thing as Alias;
            #[Attribute]
            final class Fixture {
                public function run(Closure|Throwable $value): RuntimeException {
                    $example = new Alias();
                    try { count([]); } catch (LogicException) {}
                    return new RuntimeException(DateTimeImmutable::class);
                }
                public function both(Countable&Iterator $value): void {}
            }
            PHP;
        $fixer = new GlobalScriptClassesFixer();
        $result = $fixer->fix($source);
        $this->assertStringContainsString('#[\Attribute]', $result);
        $this->assertStringContainsString('(\Closure|\Throwable $value): \RuntimeException', $result);
        $this->assertStringContainsString('new Alias()', $result);
        $this->assertStringContainsString('count([])', $result);
        $this->assertStringContainsString('(\Countable&\Iterator $value)', $result);
        $this->assertStringContainsString('catch (\LogicException)', $result);
        $this->assertStringContainsString('new \RuntimeException(\DateTimeImmutable::class)', $result);
        $this->assertSame($result, $fixer->fix($result));
        $this->assertNotEmpty(token_get_all($result, TOKEN_PARSE));
    }

    public function testNamespacedGlobalImportsAreRemovedWithoutChangingFunctionImports(): void
    {
        $source = '<?php namespace Fixture; use Closure; use Throwable; use function DI\factory; function run(Closure $f): Throwable { factory($f); return new \LogicException(); }';
        $fixture = tempnam(sys_get_temp_dir(), 'sloyka-style-');
        $this->assertNotFalse($fixture);
        try {
            file_put_contents($fixture, $source);
            $argument = escapeshellarg($fixture);
            exec("pun format $argument && pun lint --fix $argument", result_code: $status);
            $this->assertSame(0, $status);
            $result = file_get_contents($fixture);
        } finally {
            unlink($fixture);
        }
        $this->assertIsString($result);

        $this->assertStringNotContainsString('use Closure;', $result);
        $this->assertStringNotContainsString('use Throwable;', $result);
        $this->assertStringContainsString('use function DI\factory;', $result);
        $this->assertStringContainsString('(\Closure $f): \Throwable', $result);
        $this->assertNotEmpty(token_get_all($result, TOKEN_PARSE));
    }

    public function testAliasedGlobalClassesAreNotRewrittenAsDifferentClasses(): void
    {
        $source = '<?php use \LogicException as Failure; function run(): Failure { return new Failure(); }';
        $this->assertSame($source, new GlobalScriptClassesFixer()->fix($source));
    }

    public function testMultipleNamespacesAreNotRewrittenByGlobalScriptFixer(): void
    {
        $source = <<<'PHP'
            <?php
            namespace {
                use LogicException as Failure;
                function run(): Failure { return new Failure(); }
            }
            namespace Fixture {
                use Vendor\Thing;
                function run(): Thing { return new Thing(); }
            }
            PHP;
        $this->assertSame($source, new GlobalScriptClassesFixer()->fix($source));
    }
}
