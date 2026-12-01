<?php

declare(strict_types=1);

namespace Sloyka\Tooling\Style;

final class BlockCommentsFixer
{
    public function fix(string $source): string
    {
        $tokens = \PhpToken::tokenize($source);
        foreach ($tokens as $token) {
            if ($token->is(T_DOC_COMMENT) && preg_match('/@[A-Za-z][A-Za-z0-9_-]*/', $token->text) !== 1) {
                $token->text = '/*' . substr($token->text, 3);
                continue;
            }

            if ($token->is(T_DOC_COMMENT) && !str_contains($token->text, "\n")) {
                $lineStart = strrpos(substr($source, 0, $token->pos), "\n");
                $offset = $lineStart === false ? 0 : $lineStart + 1;
                $before = substr($source, $offset, $token->pos - $offset);
                $indent = substr($before, 0, strspn($before, " \t"));
                $body = trim(substr($token->text, 3, -2));
                $token->text = "/**\n" . $indent . ' * ' . $body . "\n" . $indent . ' */';
            }

            if (!$token->is(T_COMMENT)) {
                continue;
            }

            $prefix = str_starts_with($token->text, '//') ? 2 : (str_starts_with($token->text, '#') ? 1 : 0);
            if ($prefix === 0) {
                continue;
            }

            $text = trim(substr($token->text, $prefix));
            if (!str_contains($text, '*/') && preg_match('/^(?:@|phpcs:|noinspection\b|phpstan-ignore\b)/i', $text) !== 1) {
                $token->text = '/* ' . $text . ' */';
            }
        }

        return implode('', array_map(static fn(\PhpToken $token): string => $token->text, $tokens));
    }
}
