<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Response;

use MethorZ\Dto\Response\EmptyResponse;
use MethorZ\Dto\Response\JsonResponseFactory;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;

final class EmptyResponseTest extends TestCase
{
    public function testIsNoContentWithoutData(): void
    {
        $dto = new EmptyResponse();

        $this->assertSame(204, $dto->getStatusCode());
        $this->assertSame([], $dto->jsonSerialize());
    }

    public function testFactoryBuildsAResponseWithEmptyBodyAndNoContentType(): void
    {
        $psr17 = new Psr17Factory();

        $response = (new JsonResponseFactory($psr17, $psr17))->fromDto(new EmptyResponse());

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('', (string) $response->getBody());
        $this->assertFalse($response->hasHeader('Content-Type'));
    }
}
