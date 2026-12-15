<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Handler\Autowire;

use LogicException;
use MethorZ\Dto\Handler\DtoHandlerInterface;
use MethorZ\Dto\Response\JsonSerializableDto;
use MethorZ\Dto\Tests\Fixtures\Handler\TestRequestDto;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Constructor with a required built-in parameter that the container cannot supply
 */
final readonly class RequiredScalarHandler implements DtoHandlerInterface
{
    public function __construct(
        public DependencyA $first,
        public string $apiKey,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, TestRequestDto $dto): JsonSerializableDto
    {
        throw new LogicException('not called');
    }
}
