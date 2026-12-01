<?php

declare(strict_types=1);

namespace Sloyka\Tooling\Style;

use PhpCsFixer\Fixer\FixerInterface;
use PhpCsFixer\FixerDefinition\CodeSample;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;

final class BlockCommentsFixer implements FixerInterface
{
    public function getName(): string
    {
        return 'Sloyka/block_comments';
    }

    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition(
            'Use block comments for ordinary prose and preserve annotated PHPDoc.',
            [new CodeSample("<?php\n// Description\n\$value = 1;\n")],
        );
    }

    public function isCandidate(Tokens $tokens): bool
    {
        return $tokens->isAnyTokenKindsFound([T_COMMENT, T_DOC_COMMENT]);
    }

    public function isRisky(): bool
    {
        /* Removing a prose-only docblock changes its reflection metadata. */
        return true;
    }

    public function getPriority(): int
    {
        return -50;
    }

    public function supports(\SplFileInfo $file): bool
    {
        return true;
    }

    public function fix(\SplFileInfo $file, Tokens $tokens): void
    {
        foreach ($tokens as $index => $token) {
            if (!$token->isGivenKind([T_COMMENT, T_DOC_COMMENT])) {
                continue;
            }

            $content = $token->getContent();
            if ($token->isGivenKind(T_DOC_COMMENT)) {
                if (preg_match('/@[A-Za-z][A-Za-z0-9_-]*/', $content) !== 1) {
                    $tokens[$index] = new Token([T_COMMENT, '/*' . substr($content, 3)]);
                }

                continue;
            }

            $prefix = str_starts_with($content, '//') ? 2 : (str_starts_with($content, '#') ? 1 : 0);
            if ($prefix === 0) {
                continue;
            }

            $text = trim(substr($content, $prefix));
            if (
                str_contains($text, '*/')
                || preg_match('/^(?:@|phpcs:|noinspection\b|phpstan-ignore\b)/i', $text) === 1
            ) {
                /* Do not alter unsafe comment delimiters or tool directives. */
                continue;
            }

            $tokens[$index] = new Token([T_COMMENT, '/* ' . $text . ' */']);
        }
    }
}
