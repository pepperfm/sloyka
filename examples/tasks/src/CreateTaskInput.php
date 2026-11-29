<?php

declare(strict_types=1);

namespace Example\Tasks;

use LogicException;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validation;

/** DTO только после проверки исходного значения, без coercion. */
final readonly class CreateTaskInput
{
    private function __construct(public string $title)
    {
    }

    /** @return self|array{title: string} */
    public static function validate(mixed $raw): self|array
    {
        $violations = Validation::createValidator()->validate($raw, new Assert\Sequentially([
            new Assert\NotNull(message: 'Enter a title.'),
            new Assert\Type('string', message: 'Enter a text title.'),
            new Assert\Charset('UTF-8', message: 'Enter valid UTF-8 text.'),
            new Assert\NotBlank(message: 'Enter a title.', normalizer: 'trim'),
            new Assert\Length(max: 200, normalizer: 'trim', countUnit: Assert\Length::COUNT_CODEPOINTS, maxMessage: 'Use at most 200 characters.'),
        ]));
        if (count($violations) > 0) {
            return ['title' => (string) ($violations[0] ?? throw new LogicException('Missing violation.'))->getMessage()];
        }
        if (!is_string($raw)) {
            throw new LogicException('Unexpected validated type.');
        }

        return new self(trim($raw));
    }
}
