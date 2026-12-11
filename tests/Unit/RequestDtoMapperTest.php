<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit;

use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Exception\ValidationException;
use MethorZ\Dto\RequestDtoMapper;
use MethorZ\Dto\Tests\Fixtures\CastTargetsDto;
use MethorZ\Dto\Tests\Fixtures\IntFieldsDto;
use MethorZ\Dto\Tests\Fixtures\SimpleRequestDto;
use MethorZ\Dto\Tests\Fixtures\TestDtoWithId;
use MethorZ\Dto\Validator\SymfonyValidatorAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\Validator\Validation;

/**
 * Example test demonstrating testing infrastructure
 *
 * This will be expanded in Phase 2 with comprehensive coverage
 */
final class RequestDtoMapperTest extends TestCase
{
    private RequestDtoMapper $mapper;

    protected function setUp(): void
    {
        $symfonyValidator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $validator = new SymfonyValidatorAdapter($symfonyValidator);

        $this->mapper = new RequestDtoMapper($validator);
    }

    public function testMapperInitializes(): void
    {
        $this->assertInstanceOf(RequestDtoMapper::class, $this->mapper);
    }

    public function testMapThrowsExceptionForNonExistentClass(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn([]);
        $request->method('getAttributes')->willReturn([]);
        $request->method('getQueryParams')->willReturn([]);

        $this->expectException(MappingException::class);
        $this->mapper->map('NonExistentClass', $request);
    }

    public function testRouteParametersAreMappedToDto(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn([]);
        $request->method('getQueryParams')->willReturn([]);
        $request->method('getAttributes')->willReturn(['id' => '123']);

        $dto = $this->mapper->map(TestDtoWithId::class, $request);

        $this->assertInstanceOf(TestDtoWithId::class, $dto);
        $this->assertSame('123', $dto->id);
    }

    public function testRouteParametersOverrideBodyParameters(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn(['id' => 'body-id']);
        $request->method('getQueryParams')->willReturn([]);
        $request->method('getAttributes')->willReturn(['id' => 'route-id']);

        $dto = $this->mapper->map(TestDtoWithId::class, $request);

        $this->assertSame('route-id', $dto->id);
    }

    public function testRouteParametersOverrideQueryParameters(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn([]);
        $request->method('getQueryParams')->willReturn(['id' => 'query-id']);
        $request->method('getAttributes')->willReturn(['id' => 'route-id']);

        $dto = $this->mapper->map(TestDtoWithId::class, $request);

        $this->assertSame('route-id', $dto->id);
    }

    public function testPsr7InternalAttributesAreExcluded(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn([]);
        $request->method('getQueryParams')->willReturn([]);
        $request->method('getAttributes')->willReturn([
            'id' => '123',
            'handler' => 'SomeHandler',
            'middleware' => 'SomeMiddleware',
            '_route' => 'some.route',
            '_route_params' => ['id' => '123'],
            '__route__' => 'route',
            'route' => 'route.name',
            'request-target' => '/test',
            'middleware-matched' => true,
        ]);

        $dto = $this->mapper->map(TestDtoWithId::class, $request);

        // Only 'id' should be mapped
        $this->assertSame('123', $dto->id);
    }

    public function testNonScalarAttributesAreExcluded(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn([]);
        $request->method('getQueryParams')->willReturn([]);
        $request->method('getAttributes')->willReturn([
            'id' => '123',
            'object' => new \stdClass(),
            'array' => ['key' => 'value'],
        ]);

        $dto = $this->mapper->map(TestDtoWithId::class, $request);

        // Only scalar 'id' should be mapped
        $this->assertSame('123', $dto->id);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testIntegerQueryParameterIsMapped(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn([]);
        $request->method('getAttributes')->willReturn([]);
        $request->method('getQueryParams')->willReturn(['name' => 'Jane', 'age' => '42']);

        $dto = $this->mapper->map(SimpleRequestDto::class, $request);

        $this->assertSame(42, $dto->age);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testFractionalQueryParameterForIntPropertyIsRejectedInsteadOfTruncated(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn([]);
        $request->method('getAttributes')->willReturn([]);
        $request->method('getQueryParams')->willReturn(['name' => 'Jane', 'age' => '1.5']);

        $this->expectException(MappingException::class);
        $this->mapper->map(SimpleRequestDto::class, $request);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testFractionalBodyValueForIntPropertyIsRejectedInsteadOfTruncated(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn(['name' => 'Jane', 'age' => 2.5]);
        $request->method('getAttributes')->willReturn([]);
        $request->method('getQueryParams')->willReturn([]);

        $this->expectException(MappingException::class);
        $this->mapper->map(SimpleRequestDto::class, $request);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function rejectedIntBodyProvider(): iterable
    {
        yield 'null for required int' => [['count' => null]];
        yield 'null for defaulted int' => [['count' => 1, 'limit' => null]];
        yield 'true for int' => [['count' => true]];
        yield 'false for int' => [['count' => false]];
        yield 'true for nullable int' => [['count' => 1, 'nullableCount' => true]];
        yield 'false for union nullable int' => [['count' => 1, 'unionNullableCount' => false]];
    }

    /**
     * @param array<string, mixed> $body
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    #[DataProvider('rejectedIntBodyProvider')]
    public function testNullAndBoolForIntPropertyAreRejected(array $body): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn($body);
        $request->method('getAttributes')->willReturn([]);
        $request->method('getQueryParams')->willReturn([]);

        try {
            $this->mapper->map(IntFieldsDto::class, $request);
            $this->fail('Expected MappingException');
        } catch (MappingException $e) {
            $this->assertInstanceOf(CastException::class, $e->getPrevious());
        }
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testNullForNullableIntAndAbsentDefaultedIntAreKept(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn(
            ['count' => 3, 'nullableCount' => null, 'unionNullableCount' => null],
        );
        $request->method('getAttributes')->willReturn([]);
        $request->method('getQueryParams')->willReturn([]);

        $dto = $this->mapper->map(IntFieldsDto::class, $request);

        $this->assertSame(3, $dto->count);
        $this->assertNull($dto->nullableCount);
        $this->assertNull($dto->unionNullableCount);
        $this->assertSame(10, $dto->limit);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function castFailureProvider(): iterable
    {
        yield 'int' => [['amount' => 'abc'], '$amount'];
        yield 'fractional int' => [['amount' => '1.5'], '$amount'];
        yield 'DateTimeImmutable' => [['occurredAt' => 'not a date'], '$occurredAt'];
        yield 'UuidInterface' => [['id' => 'not-a-uuid'], '$id'];
        yield 'enum' => [['status' => 'bogus'], '$status'];
        yield 'nested DTO' => [['box' => ['size' => 'abc']], '$box.size'];
        yield 'nested DTO in a collection' => [
            ['items' => [['size' => 1], ['size' => 2], ['size' => 'abc']]],
            '$items[2].size',
        ];
        yield 'int collection item' => [['counts' => [1, 'abc']], '$counts[1]'];
    }

    /**
     * @param array<string, mixed> $body
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    #[DataProvider('castFailureProvider')]
    public function testCastFailureNamesTheParameter(array $body, string $parameterPath): void
    {
        try {
            $this->mapper->map(CastTargetsDto::class, $this->createBodyRequest($body));
            $this->fail('Expected MappingException');
        } catch (MappingException $e) {
            $this->assertStringContainsString(
                sprintf('Cannot cast parameter "%s": ', $parameterPath),
                $e->getMessage(),
            );
            $this->assertInstanceOf(CastException::class, $e->getPrevious());
        }
    }

    /**
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testCastFailureKeepsTheReasonAndTheOriginalException(): void
    {
        try {
            $this->mapper->map(CastTargetsDto::class, $this->createBodyRequest(['amount' => 'abc']));
            $this->fail('Expected MappingException');
        } catch (MappingException $e) {
            $this->assertSame(
                sprintf(
                    'Failed to instantiate DTO "%s": Cannot cast parameter "$amount": '
                    . 'Cannot cast value of type "string" to "int": Value is not an integer',
                    CastTargetsDto::class,
                ),
                $e->getMessage(),
            );

            $parameterException = $e->getPrevious();
            $this->assertInstanceOf(CastException::class, $parameterException);
            $original = $parameterException->getPrevious();
            $this->assertInstanceOf(CastException::class, $original);
            $this->assertSame(
                'Cannot cast value of type "string" to "int": Value is not an integer',
                $original->getMessage(),
            );
        }
    }

    /**
     * A float parameter keeps the v2 cast: a non-numeric string reaches the
     * constructor, whose TypeError already names the parameter.
     *
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testFloatFailureNamesTheParameter(): void
    {
        try {
            $this->mapper->map(CastTargetsDto::class, $this->createBodyRequest(['price' => 'abc']));
            $this->fail('Expected MappingException');
        } catch (MappingException $e) {
            $this->assertStringContainsString('$price', $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $body
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    private function createBodyRequest(array $body): ServerRequestInterface
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn($body);
        $request->method('getAttributes')->willReturn([]);
        $request->method('getQueryParams')->willReturn([]);

        return $request;
    }
}
