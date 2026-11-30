<?php

declare(strict_types=1);

namespace Example\Tasks;

use LogicException;

/** Валидация raw input по замороженному профилю A, без coercion. */
final readonly class CreateTaskInput
{
    private function __construct(public string $title)
    {
    }

    /** @return self|array{title: string} */
    public static function validate(mixed $raw): self|array
    {
        if ($raw === null) {
            return ['title' => 'Enter a title.'];
        }
        if (!is_string($raw)) {
            return ['title' => 'Enter a text title.'];
        }
        if (preg_match('//u', $raw) !== 1 || str_contains($raw, "\0")) {
            return ['title' => 'Enter valid UTF-8 text.'];
        }
        // Unicode White_Space only, not PHP trim() and not Unicode normalization.
        $space = '[\\x{0009}-\\x{000D}\\x{0020}\\x{0085}\\x{00A0}\\x{1680}\\x{2000}-\\x{200A}\\x{2028}\\x{2029}\\x{202F}\\x{205F}\\x{3000}]';
        $title = preg_replace('/^' . $space . '+|' . $space . '+$/uD', '', $raw);
        if ($title === null) {
            throw new LogicException('Title normalization failed.');
        }
        if ($title === '') {
            return ['title' => 'Enter a title.'];
        }
        if (mb_strlen($title, 'UTF-8') > 120) {
            return ['title' => 'Use at most 120 characters.'];
        }

        return new self($title);
    }
}
