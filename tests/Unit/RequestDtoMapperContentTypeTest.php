<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit;

use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\RequestDtoMapper;
use MethorZ\Dto\Tests\Fixtures\SimpleRequestDto;
use MethorZ\Dto\Validator\NullValidator;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which Content-Type headers make the mapper read the body as JSON
 */
final class RequestDtoMapperContentTypeTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function jsonContentTypes(): array
    {
        return [
            'plain' => ['application/json'],
            'mixed case' => ['Application/JSON'],
            'charset parameter' => ['application/json; charset=utf-8'],
            'upper case with parameter' => ['APPLICATION/JSON;charset=UTF-8'],
            'padded' => ['  application/json  ;  charset=utf-8'],
            'problem+json' => ['application/problem+json'],
            'vendor +json' => ['application/vnd.api+json'],
            'mixed case +json with parameter' => ['Application/Vnd.Api+JSON; charset=utf-8'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherContentTypes(): array
    {
        return [
            'text' => ['text/plain'],
            'form' => ['application/x-www-form-urlencoded'],
            'json as parameter only' => ['text/plain; format=application/json'],
            'json as prefix' => ['application/jsonp'],
            'json inside a longer subtype' => ['application/json-patch'],
            'suffix only' => ['+json'],
            'wrong type with suffix' => ['text/html+json'],
            'empty' => [''],
        ];
    }

    #[DataProvider('jsonContentTypes')]
    public function testReadsTheBodyAsJson(string $contentType): void
    {
        $dto = $this->mapper()->map(SimpleRequestDto::class, $this->request($contentType));

        $this->assertSame('from-body', $dto->name);
    }

    #[DataProvider('otherContentTypes')]
    public function testIgnoresTheBodyForOtherContentTypes(string $contentType): void
    {
        $this->expectException(MappingException::class);
        $this->expectExceptionMessage('Required parameter "name" is missing');

        $this->mapper()->map(SimpleRequestDto::class, $this->request($contentType));
    }

    public function testMalformedBodyOfAPlusJsonTypeIsRejected(): void
    {
        $request = new ServerRequest('POST', '/', ['Content-Type' => 'application/problem+json'], '{broken');

        $this->expectException(MappingException::class);
        $this->expectExceptionMessage('Request body is not valid JSON');

        $this->mapper()->map(SimpleRequestDto::class, $request);
    }

    private function mapper(): RequestDtoMapper
    {
        return new RequestDtoMapper(new NullValidator());
    }

    private function request(string $contentType): ServerRequest
    {
        return new ServerRequest('POST', '/', ['Content-Type' => $contentType], '{"name":"from-body"}');
    }
}
