<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Response;

use MethorZ\Dto\Response\JsonSerializableDto;
use Nyholm\Psr7\Response;

/**
 * A value that is a PSR-7 response and a response DTO at once
 */
class TestResponseDto extends Response implements JsonSerializableDto
{
    /**
     * @return array<string, int>
     */
    public function jsonSerialize(): array
    {
        return ['id' => 7];
    }
}
