<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Handler\Autowire;

use LogicException;
use MethorZ\Dto\Handler\DtoHandlerInterface;
use MethorZ\Dto\Response\JsonSerializableDto;
use MethorZ\Dto\Response\EmptyResponse;
use MethorZ\Dto\Tests\Fixtures\Handler\TestRequestDto;
use Psr\Http\Message\ServerRequestInterface;

final readonly class NoConstructorHandler implements DtoHandlerInterface
{
    public function __invoke(ServerRequestInterface $request, TestRequestDto $dto): JsonSerializableDto
    {
        return new EmptyResponse();
    }
}
