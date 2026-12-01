<?php

declare(strict_types=1);

namespace Framework\Tests\Integration\Routing;

use Framework\Core\Application;
use Framework\Core\ApplicationBuilder;
use Framework\Core\Registration;
use Framework\Http\HttpEntrypoint;
use Framework\Http\HttpModule;
use Framework\Routing\RouteRegistry;
use Framework\Routing\Router;
use Framework\Routing\RoutingModule;
use Framework\Routing\UrlGenerator;
use Framework\Tests\Fixtures\Core\TestModule;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function DI\factory;
use function DI\value;

final readonly class Label
{
    public function __construct(public string $value)
    {
    }
}

final readonly class ExampleController
{
    public function __construct(private Label $label)
    {
    }

    public function show(Request $request, int $id, Label $service): Response
    {
        return new JsonResponse(['id' => $id, 'label' => $this->label->value, 'same' => $service === $this->label]);
    }
}

final class ExtraResolver implements ValueResolverInterface
{
    /** @return iterable<string> */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        return match ($argument->getName()) {
            'extra' => ['resolved'],
            'id' => ['spoofed'],
            default => [],
        };
    }
}

final class SecondResolver implements ValueResolverInterface
{
    /** @return iterable<string> */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        return $argument->getName() === 'extra' ? ['second'] : [];
    }
}

final class ServiceResolver implements ValueResolverInterface
{
    /** @return iterable<Label> */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        return $argument->getName() === 'service' ? [new Label('explicit')] : [];
    }
}

final class WrongTypeResolver implements ValueResolverInterface
{
    /** @return iterable<int> */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        return $argument->getName() === 'extra' ? [123] : [];
    }
}

final class RoutingTest extends TestCase
{
    /** @param list<class-string<ValueResolverInterface>> $resolvers */
    private function builder(array $resolvers = []): ApplicationBuilder
    {
        return Application::configure(__DIR__)->with(
            new RoutingModule(__DIR__ . '/../../Fixtures/Routing/routes.php', $resolvers),
            new HttpModule(['example.test']),
            new TestModule('services', [], static function (Registration $r): void {
                $r->define(Label::class, factory(static fn (): Label => new Label('native-di')));
            }),
        );
    }

    private function request(string $path, string $method = 'GET'): Request
    {
        return Request::create('https://example.test' . $path, $method);
    }

    public function testOnlyExplicitInvokeIsAllowedAmongMagicControllerMethods(): void
    {
        $router = new Router();
        $router->get('/invoke', [ExampleController::class, '__invoke'])->name('invoke');
        self::assertSame([ExampleController::class, '__invoke'], $router->freeze()->get('invoke')->handler);
        foreach (['__construct', '__destruct', '__call', '__callStatic', '__toString', '__get', '__INVOKE'] as $method) {
            try {
                (new Router())->get('/magic', [ExampleController::class, $method]);
                self::fail('Unexpected magic controller method accepted.');
            } catch (\InvalidArgumentException $error) {
                self::assertSame('Invalid controller metadata.', $error->getMessage());
            }
        }
    }

    public function testNativeControllerAndMetadata(): void
    {
        $builder = $this->builder();
        $snapshot = $builder->declare();
        self::assertCount(21, $snapshot->metadataFor('routing', 'routes'));
        self::assertSame('items.show', $snapshot->metadataFor('routing', 'routes')[0]['name']);
        $app = $builder->build();
        self::assertSame($snapshot, $builder->declare());
        $response = $app->get(HttpEntrypoint::class)->handle($this->request('/items/42'));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"id":42,"label":"native-di","same":true}', $response->getContent());
        self::assertCount(21, $app->get(RouteRegistry::class)->routes);
    }

    /** @return iterable<string, array{string, string, int, string}> */
    public static function responses(): iterable
    {
        yield 'post' => ['/items/7', 'POST', 201, '7'];
        yield 'missing' => ['/unknown', 'GET', 404, 'Not Found'];
        yield 'constraint miss' => ['/items/abc', 'GET', 404, 'Not Found'];
        yield 'method' => ['/items/2', 'DELETE', 405, 'Method Not Allowed'];
        yield 'head' => ['/items/2', 'HEAD', 200, ''];
        yield 'head error' => ['/unknown', 'HEAD', 404, ''];
        yield 'invalid int' => ['/integer/abc', 'GET', 400, 'Bad Request'];
        yield 'overflow' => ['/integer/92233720368547758080', 'GET', 400, 'Bad Request'];
        yield 'encoded' => ['/words/hello%20world', 'GET', 200, 'hello world'];
        yield 'missing argument' => ['/missing-arg', 'GET', 500, 'Internal Server Error'];
        yield 'missing controller' => ['/missing-controller', 'GET', 500, 'Internal Server Error'];
        yield 'missing method' => ['/missing-method', 'GET', 500, 'Internal Server Error'];
        yield 'bad result' => ['/bad-result', 'GET', 500, 'Internal Server Error'];
        yield 'failure' => ['/failure', 'GET', 500, 'Internal Server Error'];
        yield 'stream' => ['/stream', 'GET', 500, 'Internal Server Error'];
        yield 'default' => ['/default', 'GET', 200, 'default'];
        yield 'scalar defaults' => ['/defaults', 'GET', 200, '[true,1.5,[],null]'];
        yield 'request priority' => ['/request/example', 'GET', 200, '/request/example'];
        yield 'unsupported mixed' => ['/unsupported', 'GET', 500, 'Internal Server Error'];
        yield 'application type error' => ['/type-error', 'GET', 500, 'Internal Server Error'];
        yield 'variadic' => ['/variadic', 'GET', 500, 'Internal Server Error'];
        yield 'overlap' => ['/overlap/static', 'GET', 200, 'dynamic:static'];
        yield 'middleware short circuit' => ['/protected', 'GET', 403, 'Forbidden'];
    }

    #[DataProvider('responses')]
    public function testResponseContract(string $path, string $method, int $status, string $content): void
    {
        $response = $this->builder()->build()->get(HttpEntrypoint::class)->handle($this->request($path, $method));
        self::assertSame($status, $response->getStatusCode());
        self::assertSame($content, $response->getContent());
        if ($status === 405) {
            self::assertSame(['GET', 'POST', 'HEAD'], explode(', ', $response->headers->get('Allow') ?? ''));
        }
    }

    public function testMatchedArgumentsWinOverSpoofedAttributesAndResolvers(): void
    {
        $request = $this->request('/priority/12?id=99&extra=query');
        $request->attributes->add([
            '_controller' => static fn (): Response => new Response('spoof'),
            '_route' => 'fake',
            '_route_params' => ['id' => '999'],
            '_check_controller_is_allowed' => true,
            'id' => '88',
            'extra' => 'fake',
            'custom' => 'preserved',
        ]);
        $response = $this->builder([ExtraResolver::class])->build()->get(HttpEntrypoint::class)->handle($request);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"id":12,"extra":"resolved","attribute":"preserved"}', $response->getContent());
        self::assertSame('priority', $request->attributes->get('_route'));
    }

    public function testExplicitResolverWinsOverServiceAndDoesNotCoerce(): void
    {
        $response = $this->builder([ServiceResolver::class])->build()->get(HttpEntrypoint::class)->handle($this->request('/items/42'));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"id":42,"label":"native-di","same":false}', $response->getContent());

        $response = $this->builder([WrongTypeResolver::class])->build()->get(HttpEntrypoint::class)->handle($this->request('/priority/12'));
        self::assertSame(500, $response->getStatusCode());
    }

    public function testAmbiguousExplicitResolversAreDeveloperError(): void
    {
        $response = $this->builder([ExtraResolver::class, SecondResolver::class])->build()
            ->get(HttpEntrypoint::class)->handle($this->request('/priority/12'));
        self::assertSame(500, $response->getStatusCode());
    }

    public function testNamedUrlGenerationAndHost(): void
    {
        $url = $this->builder()->build()->get(UrlGenerator::class);
        self::assertSame('/words/hello%20world', $url->generate('words', ['word' => 'hello world']));
        $request = Request::create('https://example.test/base/index.php/items/42', server: [
            'SCRIPT_NAME' => '/base/index.php', 'SCRIPT_FILENAME' => '/var/www/base/index.php',
        ]);
        self::assertSame('/base/index.php/items/2', $url->generate('items.show', ['id' => 2], $request));
        self::assertSame('https://example.test/base/index.php/items/2', $url->generate('items.show', ['id' => 2], $request, UrlGeneratorInterface::ABSOLUTE_URL));
        $this->expectException(SuspiciousOperationException::class);
        $url->generate('items.show', ['id' => 2], Request::create('https://evil.test'), UrlGeneratorInterface::ABSOLUTE_URL);
    }

    public function testNamedUrlCannotViolateCaseSensitiveConstraint(): void
    {
        $app = $this->builder()->build();
        $url = $app->get(UrlGenerator::class);
        self::assertSame('/upper/ABC', $url->generate('upper', ['id' => 'ABC']));
        self::assertSame(200, $app->get(HttpEntrypoint::class)->handle($this->request('/upper/ABC'))->getStatusCode());
        $this->expectException(InvalidParameterException::class);
        $url->generate('upper', ['id' => 'abc']);
    }

    public function testConstraintValidationRespectsBasePathQueryAndMethod(): void
    {
        $app = $this->builder()->build();
        $url = $app->get(UrlGenerator::class);
        $request = Request::create('https://example.test/base/index.php/upper/ABC', server: [
            'SCRIPT_NAME' => '/base/index.php', 'SCRIPT_FILENAME' => '/var/www/base/index.php',
        ]);
        self::assertSame('https://example.test/base/index.php/upper/ABC?q=one%20two', $url->generate(
            'upper',
            ['id' => 'ABC', 'q' => 'one two'],
            $request,
            UrlGeneratorInterface::ABSOLUTE_URL,
        ));
        self::assertSame('/items/2', $url->generate('items.create', ['id' => 2]));
        $this->expectException(InvalidParameterException::class);
        $url->generate('upper', ['id' => 'abc'], $request, UrlGeneratorInterface::ABSOLUTE_URL);
    }

    public function testRouteRegistryCannotBeReplacedAfterDeclaration(): void
    {
        $router = new Router();
        $router->get('/replacement', static fn (): Response => new Response('replacement'))->name('replacement');
        $builder = $this->builder()->override(RouteRegistry::class, 'routing', value($router->freeze()));
        $this->expectException(\LogicException::class);
        $builder->declare();
    }

    public function testModuleCannotReplaceStructuralRouteRegistry(): void
    {
        $router = new Router();
        $router->get('/replacement', static fn (): Response => new Response('replacement'))->name('replacement');
        $replacement = $router->freeze();
        $builder = $this->builder()->with(new TestModule('replacement', ['routing'], static function (Registration $r) use ($replacement): void {
            $r->override(RouteRegistry::class, 'routing', value($replacement));
        }));
        $this->expectException(\LogicException::class);
        $builder->declare();
    }

    public function testInvalidRoutesFileReturnFailsInDeclarations(): void
    {
        $builder = Application::configure(__DIR__)->with(new HttpModule(), new RoutingModule(__DIR__ . '/../../Fixtures/Routing/invalid-routes.php'));
        $this->expectException(\InvalidArgumentException::class);
        $builder->declare();
    }

    public function testUnmatchedRequestDoesNotUseSpoofedController(): void
    {
        $request = $this->request('/unknown');
        $request->attributes->set('_controller', static fn (): Response => new Response('spoof'));
        $request->attributes->set('_route', 'spoofed');
        $response = $this->builder()->build()->get(HttpEntrypoint::class)->handle($request);
        self::assertSame(404, $response->getStatusCode());
        self::assertFalse($request->attributes->has('_controller'));
        self::assertFalse($request->attributes->has('_route'));
    }

    public function testMissingRoutesFileFailsInDeclarations(): void
    {
        $builder = Application::configure(__DIR__)->with(new HttpModule(), new RoutingModule(__DIR__ . '/nonexistent.php'));
        $this->expectException(\InvalidArgumentException::class);
        $builder->declare();
    }
}
