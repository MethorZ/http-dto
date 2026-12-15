<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Handler\Autowire;

use LogicException;
use MethorZ\Dto\Handler\DtoHandlerInterface;
use MethorZ\Dto\Response\JsonSerializableDto;
use MethorZ\Dto\Tests\Fixtures\Handler\TestRequestDto;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Constructor with a built-in parameter between two services
 */
final readonly class MixedConstructorHandler implements DtoHandlerInterface
{
    public function __construct(
        public DependencyA $first,
        public int $limit = 5,
        public ?DependencyB $second = null,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, TestRequestDto $dto): JsonSerializableDto
    {
        throw new LogicException('not called');
    }
}
