<?php

declare(strict_types=1);

namespace Framework\Frontend;

use InvalidArgumentException;

/** Ограниченная wire-форма: map/list/scalar, без неявного экспорта объектов. */
final class PropsSerializer
{
    private const int MAX_DEPTH = 32;
    private const int MAX_NODES = 10000;
    private const int MAX_JS_INTEGER = 9007199254740991;

    /**
     * @param array<array-key, mixed> $props
     * @return array<string, mixed>
     */
    public static function export(array $props): array
    {
        $nodes = 0;
        $result = [];
        foreach ($props as $key => $value) {
            if (!is_string($key) || in_array($key, ['errors', 'csrf'], true)) {
                throw new InvalidArgumentException('Invalid or reserved page prop key.');
            }
            self::string($key);
            $result[$key] = self::normalize($value, 1, $nodes);
        }

        return $result;
    }

    private static function string(string $value): string
    {
        if (preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException('Invalid UTF-8 in page props.');
        }
        return $value;
    }

    private static function normalize(mixed $value, int $depth, int &$nodes): mixed
    {
        if ($depth > self::MAX_DEPTH || ++$nodes > self::MAX_NODES) {
            throw new InvalidArgumentException('Page props exceed structural limits.');
        }
        if ($value === null || is_bool($value)) {
            return $value;
        }
        if (is_string($value)) {
            return self::string($value);
        }
        if (is_int($value)) {
            if ($value < -self::MAX_JS_INTEGER || $value > self::MAX_JS_INTEGER) {
                throw new InvalidArgumentException('Unsafe JavaScript integer.');
            }
            return $value;
        }
        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException('Non-finite page prop.');
            }
            return $value;
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException('Unsupported page prop type.');
        }
        $list = array_is_list($value);
        $copy = [];
        foreach ($value as $key => $item) {
            if (!$list && !is_string($key)) {
                throw new InvalidArgumentException('Ambiguous page prop map.');
            }
            if (is_string($key)) {
                self::string($key);
            }
            $copy[$key] = self::normalize($item, $depth + 1, $nodes);
        }
        return $copy;
    }
}
