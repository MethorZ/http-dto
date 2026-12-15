<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Handler;

use MethorZ\Dto\Handler\DtoHandlerInterface;

/**
 * Misconfigured handler: returns neither a response DTO nor a response
 */
final class TestBadReturnHandler implements DtoHandlerInterface
{
    public function __invoke(mixed $request, TestRequestDto $dto): string
    {
        return 'not a response';
    }
}
