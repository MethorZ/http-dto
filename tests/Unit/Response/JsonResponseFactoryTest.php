<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Response;

use JsonException;
use MethorZ\Dto\Response\AbstractDto;
use MethorZ\Dto\Response\JsonResponseFactory;
use MethorZ\Dto\Tests\Fixtures\Handler\TestResponseDto;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;

use const JSON_PRETTY_PRINT;

final class JsonResponseFactoryTest extends TestCase
{
    private JsonResponseFactory $factory;

    protected function setUp(): void
    {
        $psr17 = new Psr17Factory();
        $this->factory = new JsonResponseFactory($psr17, $psr17);
    }

    public function testCreatesJsonResponseWithStatusAndHeaders(): void
    {
        $response = $this->factory->create(['a' => 1], 201, ['X-Request-Id' => 'abc']);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame('application/json', $response->getHeaderLine('Content-Type'));
        $this->assertSame('abc', $response->getHeaderLine('X-Request-Id'));
        $this->assertSame('{"a":1}', (string) $response->getBody());
    }

    public function testDefaultFlagsEscapeMarkupCharacters(): void
    {
        $response = $this->factory->create(['t' => '<a href="x">&\'</a>']);

        $this->assertSame(
            '{"t":"\u003Ca href=\u0022x\u0022\u003E\u0026\u0027\u003C/a\u003E"}',
            (string) $response->getBody(),
        );
    }

    public function testCustomOptionsStillThrowOnEncodingErrors(): void
    {
        $this->expectException(JsonException::class);

        $this->factory->create(["\xB1\x31"], 200, [], JSON_PRETTY_PRINT);
    }

    public function testCustomOptionsAreApplied(): void
    {
        $response = $this->factory->create(['a' => 1], 200, [], JSON_PRETTY_PRINT);

        $this->assertSame("{\n    \"a\": 1\n}", (string) $response->getBody());
    }

    public function testFromDtoUsesTheStatusCodeOfTheDto(): void
    {
        $response = $this->factory->fromDto(new TestResponseDto('v'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('{"value":"v"}', (string) $response->getBody());
    }

    public function testNoContentStatusNeverCarriesABody(): void
    {
        $dto = new readonly class extends AbstractDto {
            public function __construct(public string $secret = 'x')
            {
            }

            public function getStatusCode(): int
            {
                return 204;
            }
        };

        $response = $this->factory->fromDto($dto);

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('', (string) $response->getBody());
        $this->assertFalse($response->hasHeader('Content-Type'));
    }
}
