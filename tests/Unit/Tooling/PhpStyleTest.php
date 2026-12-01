<?php

declare(strict_types=1);

namespace Framework\Tests\Unit\Tooling;

use PhpCsFixer\Fixer\Import\GlobalNamespaceImportFixer;
use PhpCsFixer\Fixer\Import\NoUnusedImportsFixer;
use PhpCsFixer\Tokenizer\Tokens;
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
        $tokens = Tokens::fromCode($source);
        $file = new \SplFileInfo('fixture.php');
        $fixer->fix($file, $tokens);
        $result = $tokens->generateCode();

        self::assertStringStartsWith("#!/usr/bin/env php\n", $result);
        self::assertStringContainsString('/* A plain description. */', $result);
        self::assertStringContainsString('/* plain line */', $result);
        self::assertStringContainsString('/* hash comment */', $result);
        self::assertStringContainsString('/** @internal */', $result);
        self::assertStringContainsString('/** @var list<string> $items */', $result);
        self::assertStringContainsString("['// literal', '# literal', '/** literal */']", $result);
        self::assertStringContainsString('// @phpstan-ignore-next-line', $result);
        self::assertStringContainsString('// contains */ and cannot safely become a block', $result);
        $fixer->fix($file, $tokens);
        self::assertSame($result, $tokens->generateCode());
        self::assertNotEmpty(token_get_all($result, TOKEN_PARSE));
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
        $file = new \SplFileInfo('fixture.php');
        $tokens = Tokens::fromCode($source);
        $fixer = new GlobalScriptClassesFixer();
        self::assertTrue($fixer->isCandidate($tokens));
        $fixer->fix($file, $tokens);
        $result = $tokens->generateCode();
        self::assertStringContainsString('#[\Attribute]', $result);
        self::assertStringContainsString('(\Closure|\Throwable $value): \RuntimeException', $result);
        self::assertStringContainsString('new Alias()', $result);
        self::assertStringContainsString('count([])', $result);
        self::assertStringContainsString('(\Countable&\Iterator $value)', $result);
        self::assertStringContainsString('catch (\LogicException)', $result);
        self::assertStringContainsString('new \RuntimeException(\DateTimeImmutable::class)', $result);
        $fixer->fix($file, $tokens);
        self::assertSame($result, $tokens->generateCode());
        self::assertNotEmpty(token_get_all($result, TOKEN_PARSE));
    }

    public function testNamespacedGlobalImportsAreRemovedWithoutChangingFunctionImports(): void
    {
        $source = '<?php namespace Fixture; use Closure; use Throwable; use function DI\factory; function run(Closure $f): Throwable { factory($f); return new \LogicException(); }';
        $tokens = Tokens::fromCode($source);
        $file = new \SplFileInfo('fixture.php');
        $fixer = new GlobalNamespaceImportFixer();
        $fixer->configure(['import_classes' => false]);
        $fixer->fix($file, $tokens);
        (new NoUnusedImportsFixer())->fix($file, $tokens);
        $result = $tokens->generateCode();

        self::assertStringNotContainsString('use Closure;', $result);
        self::assertStringNotContainsString('use Throwable;', $result);
        self::assertStringContainsString('use function DI\factory;', $result);
        self::assertStringContainsString('(\Closure $f): \Throwable', $result);
        self::assertNotEmpty(token_get_all($result, TOKEN_PARSE));
    }

    public function testAliasedGlobalClassesAreNotRewrittenAsDifferentClasses(): void
    {
        $source = '<?php use \LogicException as Failure; function run(): Failure { return new Failure(); }';
        $tokens = Tokens::fromCode($source);
        $file = new \SplFileInfo('fixture.php');
        $fixer = new GlobalScriptClassesFixer();
        self::assertTrue($fixer->isCandidate($tokens));
        $fixer->fix($file, $tokens);
        self::assertSame($source, $tokens->generateCode());
        self::assertNotEmpty(token_get_all($tokens->generateCode(), TOKEN_PARSE));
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
        $tokens = Tokens::fromCode($source);
        $fixer = new GlobalScriptClassesFixer();
        self::assertFalse($fixer->isCandidate($tokens));
        self::assertSame($source, $tokens->generateCode());
        self::assertNotEmpty(token_get_all($tokens->generateCode(), TOKEN_PARSE));
    }
}
