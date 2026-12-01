<?php

declare(strict_types=1);

namespace Sloyka\Tests\Integration\Routing;

use Sloyka\Core\Application;
use Sloyka\Core\ApplicationBuilder;
use Sloyka\Core\Composition\Registration;
use Sloyka\Http\HttpEntrypoint;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\Routes\RouteRegistry;
use Sloyka\Routing\Router;
use Sloyka\Routing\RoutingModule;
use Sloyka\Routing\Url\UrlGenerator;
use Sloyka\Routing\Url\UrlReference;
use Sloyka\Tests\Fixtures\Core\TestModule;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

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
    /**
     * @return iterable<string>
     */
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
    /**
     * @return iterable<string>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        return $argument->getName() === 'extra' ? ['second'] : [];
    }
}

final class ServiceResolver implements ValueResolverInterface
{
    /**
     * @return iterable<Label>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        return $argument->getName() === 'service' ? [new Label('explicit')] : [];
    }
}

final class WrongTypeResolver implements ValueResolverInterface
{
    /**
     * @return iterable<int>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        return $argument->getName() === 'extra' ? [123] : [];
    }
}

final class RoutingTest extends TestCase
{
    /**
     * @param list<class-string<ValueResolverInterface>> $resolvers
     */
    private function builder(array $resolvers = []): ApplicationBuilder
    {
        return Application::configure(__DIR__)->with(
            new RoutingModule(__DIR__ . '/../../Fixtures/Routing/routes.php', $resolvers),
            new HttpModule(['example.test']),
            new TestModule('services', [], static function (Registration $r): void {
                $r->define(Label::class, factory(static fn(): Label => new Label('native-di')));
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
        $this->assertSame([ExampleController::class, '__invoke'], $router->freeze()->get('invoke')->handler);
        foreach (['__construct', '__destruct', '__call', '__callStatic', '__toString', '__get', '__INVOKE'] as $method) {
            try {
                new Router()->get('/magic', [ExampleController::class, $method]);
                $this->fail('Unexpected magic controller method accepted.');
            } catch (\InvalidArgumentException $error) {
                $this->assertSame('Invalid controller metadata.', $error->getMessage());
            }
        }
    }

    public function testNativeControllerAndMetadata(): void
    {
        $builder = $this->builder();
        $snapshot = $builder->declare();
        $this->assertCount(22, $snapshot->metadataFor('routing', 'routes'));
        $this->assertSame('items.show', $snapshot->metadataFor('routing', 'routes')[0]['name']);
        $app = $builder->build();
        $this->assertSame($snapshot, $builder->declare());
        $response = $app->get(HttpEntrypoint::class)->handle($this->request('/items/42'));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('{"id":42,"label":"native-di","same":true}', $response->getContent());
        $this->assertCount(22, $app->get(RouteRegistry::class)->routes);
    }

    #[DataProvider('provideResponseContractCases')]
    public function testResponseContract(string $path, string $method, int $status, string $content): void
    {
        $response = $this->builder()->build()->get(HttpEntrypoint::class)->handle($this->request($path, $method));
        $this->assertSame($status, $response->getStatusCode());
        $this->assertSame($content, $response->getContent());
        if ($status === 405) {
            $this->assertSame(['GET', 'POST', 'HEAD'], explode(', ', $response->headers->get('Allow') ?? ''));
        }
    }

    /**
     * @return iterable<string, array{string, string, int, string}>
     */
    public static function provideResponseContractCases(): iterable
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

    public function testMatchedArgumentsWinOverSpoofedAttributesAndResolvers(): void
    {
        $request = $this->request('/priority/12?id=99&extra=query');
        $request->attributes->add([
            '_controller' => static fn(): Response => new Response('spoof'),
            '_route' => 'fake',
            '_route_params' => ['id' => '999'],
            '_check_controller_is_allowed' => true,
            'id' => '88',
            'extra' => 'fake',
            'custom' => 'preserved',
        ]);
        $response = $this->builder([ExtraResolver::class])->build()->get(HttpEntrypoint::class)->handle($request);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('{"id":12,"extra":"resolved","attribute":"preserved"}', $response->getContent());
        $this->assertSame('priority', $request->attributes->get('_route'));
    }

    public function testExplicitResolverWinsOverServiceAndDoesNotCoerce(): void
    {
        $response = $this->builder([ServiceResolver::class])->build()->get(HttpEntrypoint::class)->handle($this->request('/items/42'));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('{"id":42,"label":"native-di","same":false}', $response->getContent());

        $response = $this->builder([WrongTypeResolver::class])->build()->get(HttpEntrypoint::class)->handle($this->request('/priority/12'));
        $this->assertSame(500, $response->getStatusCode());
    }

    public function testAmbiguousExplicitResolversAreDeveloperError(): void
    {
        $response = $this->builder([ExtraResolver::class, SecondResolver::class])->build()
            ->get(HttpEntrypoint::class)->handle($this->request('/priority/12'));
        $this->assertSame(500, $response->getStatusCode());
    }

    public function testWrappedRequestUsesTheNativeRequestAndMapsInputErrors(): void
    {
        $entry = $this->builder()->build()->get(HttpEntrypoint::class);
        $url = 'http://example.test/request-input/matched?name=query';
        $request = Request::create($url, 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{"name":"body","key":"0042"}');
        $response = $entry->handle($request);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('{"same":true,"body":"body","query":"query","key":42,"type":"integer"}', $response->getContent());

        $form = Request::create($url, 'POST', ['name' => 'form'], server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']);
        $this->assertSame('{"same":true,"body":"form","query":"query","key":0,"type":"integer"}', $entry->handle($form)->getContent());

        foreach (['[]', '{"name":'] as $invalid) {
            $bad = Request::create($url, 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: $invalid);
            $this->assertSame(400, $entry->handle($bad)->getStatusCode());
        }
        $plain = Request::create($url, 'POST', server: ['CONTENT_TYPE' => 'text/plain'], content: 'name=body');
        $this->assertSame(415, $entry->handle($plain)->getStatusCode());
    }

    public function testNamedUrlGenerationAndHost(): void
    {
        $url = $this->builder()->build()->get(UrlGenerator::class);
        $this->assertSame('/words/hello%20world', $url->generate('words', ['word' => 'hello world']));
        $request = Request::create('https://example.test/base/index.php/items/42', server: [
            'SCRIPT_NAME' => '/base/index.php', 'SCRIPT_FILENAME' => '/var/www/base/index.php',
        ]);
        $this->assertSame('/base/index.php/items/2', $url->generate('items.show', ['id' => 2], $request));
        $this->assertSame('https://example.test/base/index.php/items/2', $url->generate('items.show', ['id' => 2], $request, UrlReference::AbsoluteUrl));
        $this->expectException(SuspiciousOperationException::class);
        $url->generate('items.show', ['id' => 2], Request::create('https://evil.test'), UrlReference::AbsoluteUrl);
    }

    public function testAbsoluteUrlRequiresARequest(): void
    {
        $url = $this->builder()->build()->get(UrlGenerator::class);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Absolute URL requires a validated request.');
        $url->generate('items.show', ['id' => 2], referenceType: UrlReference::AbsoluteUrl);
    }

    public function testNamedUrlCannotViolateCaseSensitiveConstraint(): void
    {
        $app = $this->builder()->build();
        $url = $app->get(UrlGenerator::class);
        $this->assertSame('/upper/ABC', $url->generate('upper', ['id' => 'ABC']));
        $this->assertSame(200, $app->get(HttpEntrypoint::class)->handle($this->request('/upper/ABC'))->getStatusCode());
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
        $this->assertSame('https://example.test/base/index.php/upper/ABC?q=one%20two', $url->generate(
            'upper',
            ['id' => 'ABC', 'q' => 'one two'],
            $request,
            UrlReference::AbsoluteUrl,
        ));
        $this->assertSame('/items/2', $url->generate('items.create', ['id' => 2]));
        $this->expectException(InvalidParameterException::class);
        $url->generate('upper', ['id' => 'abc'], $request, UrlReference::AbsoluteUrl);
    }

    public function testRouteRegistryCannotBeReplacedAfterDeclaration(): void
    {
        $router = new Router();
        $router->get('/replacement', static fn(): Response => new Response('replacement'))->name('replacement');
        $builder = $this->builder()->override(RouteRegistry::class, 'routing', value($router->freeze()));
        $this->expectException(\LogicException::class);
        $builder->declare();
    }

    public function testModuleCannotReplaceStructuralRouteRegistry(): void
    {
        $router = new Router();
        $router->get('/replacement', static fn(): Response => new Response('replacement'))->name('replacement');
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
        $request->attributes->set('_controller', static fn(): Response => new Response('spoof'));
        $request->attributes->set('_route', 'spoofed');
        $response = $this->builder()->build()->get(HttpEntrypoint::class)->handle($request);
        $this->assertSame(404, $response->getStatusCode());
        $this->assertFalse($request->attributes->has('_controller'));
        $this->assertFalse($request->attributes->has('_route'));
    }

    public function testMissingRoutesFileFailsInDeclarations(): void
    {
        $builder = Application::configure(__DIR__)->with(new HttpModule(), new RoutingModule(__DIR__ . '/nonexistent.php'));
        $this->expectException(\InvalidArgumentException::class);
        $builder->declare();
    }
}
