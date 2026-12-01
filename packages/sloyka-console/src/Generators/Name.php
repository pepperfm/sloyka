<?php

declare(strict_types=1);

namespace Sloyka\Console\Generators;

/*
 * Portable ASCII class/page names, not arbitrary filesystem paths.
 */
final class Name
{
    /**
     * @return non-empty-list<string>
     */
    public static function segments(string $name, bool $page = false): array
    {
        if (
            $name === ''
            || strlen($name) > 240
            || ($page && str_contains($name, '\\'))
            || (str_contains($name, '/') && str_contains($name, '\\'))
        ) {
            throw new \InvalidArgumentException('Invalid generator name.');
        }
        $parts = explode('/', str_replace('\\', '/', $name));
        if (count($parts) > 8) {
            throw new \InvalidArgumentException('Generator name is too deeply nested.');
        }
        foreach ($parts as $part) {
            if (
                preg_match('/^[A-Z][A-Za-z0-9_]{0,79}$/D', $part) !== 1
                || preg_match('/^(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])$/iD', $part) === 1
                || (!$page && self::reserved($part))
            ) {
                throw new \InvalidArgumentException('Invalid or reserved generator name segment.');
            }
        }

        return $parts;
    }

    private static function reserved(string $part): bool
    {
        /* Keywords have dedicated lexer tokens; scalar/pseudo types may be T_STRING. */
        $tokens = token_get_all('<?php ' . $part);
        return !isset($tokens[1])
            || !is_array($tokens[1])
            || $tokens[1][0] !== T_STRING
            || in_array(strtolower($part), [
                'self', 'parent', 'static', 'int', 'float', 'bool', 'string', 'object',
                'mixed', 'never', 'void', 'null', 'true', 'false', 'resource', 'numeric',
                'scalar', 'iterable', 'enum', 'readonly', 'fn', 'match', 'callable',
            ], true);
    }
}
