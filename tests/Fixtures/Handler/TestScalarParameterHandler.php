<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Handler;

use MethorZ\Dto\Handler\DtoHandlerInterface;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Misconfigured handler: the second parameter is not a class type
 */
final class TestScalarParameterHandler implements DtoHandlerInterface, RequestHandlerInterface
{
    public function __invoke(ServerRequestInterface $request, int $dto): ResponseInterface
    {
        return new Response();
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response();
    }
}
