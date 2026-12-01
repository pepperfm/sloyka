<?php

declare(strict_types=1);

namespace Sloyka\Tests\Integration\Tasks;

use Example\Tasks\CreateTaskInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TaskStoreTest extends TestCase
{
    #[DataProvider('provideProfileAValidationCases')]
    public function testProfileAValidation(mixed $value, bool $valid, ?string $normalized): void
    {
        $input = CreateTaskInput::validate($value);
        if ($valid) {
            $this->assertInstanceOf(CreateTaskInput::class, $input);
            $this->assertSame($normalized, $input->title);
        } else {
            $this->assertIsArray($input);
            $this->assertNotSame('', $input['title']);
        }
    }

    /**
     * @return iterable<string, array{mixed, bool, ?string}>
     */
    public static function provideProfileAValidationCases(): iterable
    {
        $path = dirname(__DIR__, 3) . '/research/profile-a/validation-cases.json';
        $json = file_get_contents($path);
        if ($json === false) {
            throw new \LogicException('Missing frozen validation cases.');
        }
        $cases = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($cases) || !is_array($cases['title_cases'] ?? null)) {
            throw new \LogicException('Invalid validation fixture.');
        }
        foreach ($cases['title_cases'] as $case) {
            if (!is_array($case) || !is_string($case['name'] ?? null) || !is_bool($case['valid'] ?? null)) {
                throw new \LogicException('Invalid validation case.');
            }
            $normalized = $case['normalized'] ?? null;
            if ($normalized !== null && !is_string($normalized)) {
                throw new \LogicException('Invalid normalized title.');
            }
            yield $case['name'] => [$case['input'] ?? null, $case['valid'], $normalized];
        }
        yield 'malformed UTF-8' => ["\xc3\x28", false, null];
        yield 'UTF-8 surrogate' => ["\xed\xa0\x80", false, null];
    }
}
