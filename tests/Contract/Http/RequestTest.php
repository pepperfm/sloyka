<?php

declare(strict_types=1);

namespace Sloyka\Tests\Contract\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sloyka\Http\Request;
use Sloyka\Http\Transport\RequestValues;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

enum RequestMode: string
{
    case Open = 'open';
}

enum RequestPriority: int
{
    case High = 2;
}

final class RequestTest extends TestCase
{
    public function testSourcesAndStrictConversions(): void
    {
        $native = SymfonyRequest::create(
            '/?email=query@example.test&page=2',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json; charset=utf-8'],
            content: '{"email":"  BODY@example.test  ","enabled":"0","tags":["one"],"score":"1.25","mode":"open","priority":"2","empty":null,"number":123}',
        );
        $native->attributes->set('email', 'server@example.test');
        $request = new Request($native);

        $this->assertSame($native, $request->native());
        $this->assertSame('  BODY@example.test  ', $request->str('email'));
        $this->assertSame('query@example.test', $request->query()->string('email'));
        $this->assertSame('server@example.test', $request->attributes()->string('email'));
        $this->assertSame(2, $request->query()->int('page', 1));
        $this->assertSame('123', $request->str('number'));
        $this->assertSame(1, $request->integer('page', 1));
        $this->assertFalse($request->boolean('enabled'));
        $this->assertSame(['one'], $request->array('tags'));
        $this->assertSame(1.25, $request->float('score'));
        $this->assertSame(RequestMode::Open, $request->enum('mode', RequestMode::class));
        $this->assertSame(RequestPriority::High, $request->enum('priority', RequestPriority::class));
        $this->assertNull($request->input('empty', 'fallback'));
        $this->assertSame('fallback', $request->input('missing', 'fallback'));
    }

    #[DataProvider('provideInvalidValuesUseTheTypedDefaultCases')]
    public function testInvalidValuesUseTheTypedDefault(string $method, mixed $value): void
    {
        $values = new RequestValues(['field' => $value]);
        $actual = match ($method) {
            'integer' => $values->int('field', 7),
            'float' => $values->float('field', 1.5),
            'boolean' => $values->bool('field', true),
            'array' => $values->array('field', ['fallback']),
            'str' => $values->str('field', 'fallback'),
            default => throw new \LogicException('Unknown test conversion.'),
        };
        $this->assertSame(match ($method) {
            'integer' => 7,
            'float' => 1.5,
            'boolean' => true,
            'array' => ['fallback'],
            'str' => 'fallback',
        }, $actual);

    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideInvalidValuesUseTheTypedDefaultCases(): iterable
    {
        yield 'integer suffix' => ['integer', '12abc'];
        yield 'integer overflow' => ['integer', str_repeat('9', 30)];
        yield 'infinite float' => ['float', '9e999'];
        yield 'ambiguous boolean' => ['boolean', 'not-a-bool'];
        yield 'scalar instead of array' => ['array', 'single'];
        yield 'explicit null is not a missing string' => ['str', null];
    }
}
