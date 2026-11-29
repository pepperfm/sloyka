<?php

declare(strict_types=1);

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validation;

/** DTO создаётся только после проверки исходного значения. */
final readonly class TaskInput
{
    private function __construct(public string $title)
    {
    }

    /** @return self|array{title: string} */
    public static function validate(mixed $raw): self|array
    {
        $violations = Validation::createValidator()->validate($raw, new Assert\Sequentially([
            new Assert\NotNull(),
            new Assert\Type('string'),
            new Assert\Charset('UTF-8'),
            new Assert\NotBlank(normalizer: 'trim'),
            new Assert\Length(max: 80),
        ]));
        if (count($violations) > 0) {
            $violation = $violations[0] ?? throw new LogicException('Missing validation violation');

            return ['title' => (string) $violation->getMessage()];
        }
        if (!is_string($raw)) {
            throw new LogicException('Invalid DTO input');
        }

        return new self(trim($raw));
    }

    /** @return array{title: string} */
    public function toArray(): array
    {
        return ['title' => $this->title];
    }
}
