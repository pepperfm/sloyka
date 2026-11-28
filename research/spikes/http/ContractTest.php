<?php

declare(strict_types=1);

namespace Framework\Spikes\HttpTests;

use Framework\Spikes\Shared\Http\Effects;
use Framework\Spikes\Shared\Http\InputError;
use Framework\Spikes\Shared\Http\Policy;
use Framework\Spikes\Shared\Http\Routes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouteCollection;

abstract class ContractTest extends TestCase
{
    abstract protected function handle(Request $request, Effects $effects, string $identity = 'A'): Response;

    /** @param list<string> $steps
     * @param array<string,string> $headers
     */
    #[DataProvider('cases')]
    public function testHttpContract(string $method, string $path, int $status, string $body, array $steps, array $headers = [], ?string $allow = null): void
    {
        $request = Request::create('http://fixture.test'.$path, $method);
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }
        $effects = new Effects();
        $response = $this->handle($request, $effects);
        self::assertSame($status, $response->getStatusCode());
        self::assertSame($body, $response->getContent());
        self::assertSame($steps, $effects->steps);
        self::assertTrue($effects->closed);
        if ($allow !== null) {
            $header = $response->headers->get('Allow');
            self::assertNotNull($header);
            $actual = array_map('trim', explode(',', $header));
            sort($actual);
            self::assertSame(explode(',', $allow), $actual);
        }
    }

    /** @return iterable<string,array{0:string,1:string,2:int,3:string,4:list<string>,5?:array<string,string>,6?:string}> */
    public static function cases(): iterable
    {
        $ok = ['global.in','route.in','handler','route.out','global.out','cleanup'];
        $outer = ['global.in','global.out','cleanup'];
        $route = ['global.in','route.in','route.out','global.out','cleanup'];
        $normalize = ['global.in','route.in','handler','normalize','route.out','global.out','cleanup'];
        yield 'closure' => ['GET','/health',200,'ok',$ok];
        yield 'static before dynamic' => ['GET','/hello/static',200,'static',$ok];
        yield 'decoded name' => ['GET','/hello/A%20B?name=wrong',200,'A B',$ok];
        yield 'typed parameter and resolver priority' => ['GET','/number/42?id=99',200,'hello:A:42:resolver:hello:99',$ok];
        yield 'request before route attributes' => ['GET','/request/spoofed',200,'/request/spoofed',$ok];
        yield 'explicit scalar resolver' => ['GET','/resolved-id',200,'999',$ok];
        yield 'POST' => ['POST','/tasks',201,'created',$ok];
        yield 'HEAD' => ['HEAD','/health',200,'',$ok];
        yield '404' => ['GET','/absent',404,'Not Found',$outer];
        yield 'constraint miss' => ['GET','/number/bad',404,'Not Found',$outer];
        yield '405' => ['GET','/tasks',405,'Method Not Allowed',$outer,[],'POST'];
        yield 'strict numeric failure' => ['GET','/loose/no',400,'Bad Request',$route];
        yield 'overflow' => ['GET','/number/999999999999999999999999',400,'Bad Request',$route];
        yield 'missing argument' => ['GET','/missing-arg',500,'Internal Server Error',$route];
        yield 'page normalization' => ['GET','/page',200,'page:fixture',$normalize];
        yield 'bad return' => ['GET','/bad-return',500,'Internal Server Error',$normalize];
        yield 'handler error' => ['GET','/fails',500,'Internal Server Error',$ok];
        yield 'handler type error' => ['GET','/type-failure',500,'Internal Server Error',$ok];
        yield 'short circuit' => ['GET','/short',403,'Forbidden',$route];
        yield 'route middleware error' => ['GET','/middleware-failure',500,'Internal Server Error',$route];
        yield 'global failure' => ['GET','/health',500,'Internal Server Error',$outer,['X-Fixture-Global-Failure'=>'1']];
        yield 'untrusted host' => ['GET','/health',400,'Bad Request',$outer,['Host'=>'evil.test']];
        yield 'malformed host' => ['GET','/health',400,'Bad Request',$outer,['Host'=>'invalid host']];
    }

    public function testSameDispatcherFreshGraphsAfterFailure(): void
    {
        foreach (['A','B','failure','C'] as $name) {
            $effects = new Effects();
            $path = $name === 'failure' ? '/fails' : '/number/7';
            $response = $this->handle(Request::create('http://fixture.test'.$path), $effects, $name);
            self::assertSame($name === 'failure' ? 500 : 200, $response->getStatusCode());
            self::assertSame($name === 'failure' ? 'Internal Server Error' : 'hello:'.$name.':7:resolver:hello:', $response->getContent());
            self::assertTrue($effects->closed);
            self::assertSame(['global.in','route.in','handler','route.out','global.out','cleanup'], $effects->steps);
        }
    }

    public function testUrlGenerationAndTrustedBasePath(): void
    {
        $request = Request::create('http://fixture.test/base/index.php/hello/A', server: [
            'SCRIPT_NAME' => '/base/index.php',
            'SCRIPT_FILENAME' => '/var/www/base/index.php',
            'PHP_SELF' => '/base/index.php/hello/A',
        ]);
        $context = Policy::context($request);
        self::assertSame('/base/index.php', $context->getBaseUrl());
        $generator = new UrlGenerator(Routes::build(), $context);
        self::assertSame('/base/index.php/hello/A%20B', $generator->generate('hello', ['name'=>'A B']));
        self::assertSame('http://fixture.test/base/index.php/hello/A%20B', $generator->generate('hello', ['name'=>'A B'], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    public function testUntrustedHostCannotGenerateAbsoluteUrl(): void
    {
        $this->expectException(InputError::class);
        Policy::context(Request::create('http://evil.test/health'));
    }

    public function testDuplicateName(): void
    {
        $routes = new RouteCollection();
        Routes::add($routes,'same','/a','GET',static fn (): Response => new Response());
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Duplicate route name');
        Routes::add($routes,'same','/b','GET',static fn (): Response => new Response());
    }

    public function testDuplicateMethodPath(): void
    {
        $routes = new RouteCollection();
        Routes::add($routes,'a','/a','GET',static fn (): Response => new Response());
        Routes::add($routes,'post','/a','POST',static fn (): Response => new Response());
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Duplicate method/path');
        Routes::add($routes,'b','/a','GET',static fn (): Response => new Response());
    }

    public function testMalformedHostCannotGenerateAbsoluteUrl(): void
    {
        $request = Request::create('http://fixture.test/health');
        $request->headers->set('Host', 'invalid host');
        $this->expectException(InputError::class);
        Policy::context($request);
    }

    /** @param array<string,mixed> $attributes
     * @param list<string> $steps
     */
    #[DataProvider('prepopulatedCases')]
    public function testOnlyMatchedRouteMetadataIsTrusted(string $path, array $attributes, int $status, string $body, array $steps): void
    {
        $request = Request::create('http://fixture.test'.$path);
        $request->attributes->add($attributes);
        if ($request->attributes->has('_controller')) {
            $request->attributes->set('_controller', static fn (): Response => new Response('prepopulated'));
        }
        $effects = new Effects();
        $response = $this->handle($request, $effects);
        self::assertSame($status, $response->getStatusCode());
        self::assertSame($body, $response->getContent());
        self::assertSame($steps, $effects->steps);
        self::assertTrue($effects->closed);
        self::assertSame('keep', $request->attributes->get('fixture_custom'));
    }

    /** @return iterable<string,array{string,array<string,mixed>,int,string,list<string>}> */
    public static function prepopulatedCases(): iterable
    {
        $outer = ['global.in','global.out','cleanup'];
        $route = ['global.in','route.in','route.out','global.out','cleanup'];
        $ok = ['global.in','route.in','handler','route.out','global.out','cleanup'];
        yield 'controller on missing route' => ['/absent', ['_controller'=>true,'_route'=>'health','fixture_custom'=>'keep'],404,'Not Found',$outer];
        yield 'controller on valid route' => ['/health', ['_controller'=>true,'_route'=>'spoof','fixture_custom'=>'keep'],200,'ok',$ok];
        yield 'arbitrary argument attribute' => ['/missing-arg', ['id'=>'42','fixture_custom'=>'keep'],500,'Internal Server Error',$route];
        yield 'spoofed route params' => ['/missing-arg', ['_route_params'=>['id'=>'42'],'fixture_custom'=>'keep'],500,'Internal Server Error',$route];
        yield 'spoofed resolver flag' => ['/missing-arg', ['_fixture_allow_id_resolver'=>true,'fixture_custom'=>'keep'],500,'Internal Server Error',$route];
        yield 'matched route wins' => ['/number/7', ['id'=>'42','_route_params'=>['id'=>'99'],'fixture_custom'=>'keep'],200,'hello:A:7:resolver:hello:',$ok];
    }
}
