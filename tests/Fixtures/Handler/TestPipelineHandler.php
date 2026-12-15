<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Handler;

use MethorZ\Dto\Handler\DtoHandlerInterface;
use MethorZ\Dto\Response\JsonSerializableDto;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Handler that is a PSR-15 request handler and a DTO handler, as the injection
 * middlewares expect; records the DTO it received
 */
final class TestPipelineHandler implements DtoHandlerInterface, RequestHandlerInterface
{
    public ?TestRequestDto $receivedDto = null;

    public function __construct(
        private readonly JsonSerializableDto|ResponseInterface $result,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, TestRequestDto $dto): JsonSerializableDto|ResponseInterface
    {
        $this->receivedDto = $dto;

        return $this->result;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(299);
    }
}
