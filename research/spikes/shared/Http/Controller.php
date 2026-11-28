<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Http;

use Framework\Spikes\Shared\Di\FixtureConfig;
use Framework\Spikes\Shared\Di\Greeting;
use Framework\Spikes\Shared\Di\OperationIdentity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class Controller
{
    public function __construct(
        private Greeting $greeting,
        private OperationIdentity $identity,
        private Effects $effects,
    ) {}

    public function show(Request $request, int $id, FixtureConfig $config, Greeting $greeting): Response
    {
        $this->effects->mark('handler');
        return new Response(implode(':', [
            $this->greeting->message(), $this->identity->value,
            (string) $id, $config->prefix, $greeting->message(),
            (string) $request->query->get('id', ''),
        ]));
    }

    public function page(): PageValue
    {
        $this->effects->mark('handler');
        return new PageValue('fixture');
    }

    public function badReturn(): string
    {
        $this->effects->mark('handler');
        return 'private fixture detail';
    }

    public function fails(): Response
    {
        $this->effects->mark('handler');
        throw new \RuntimeException('private fixture detail');
    }

    public function typeFailure(): Response
    {
        $this->effects->mark('handler');
        throw new \TypeError('private fixture detail');
    }
}
