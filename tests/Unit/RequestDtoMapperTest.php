<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit;

use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Exception\ValidationException;
use MethorZ\Dto\RequestDtoMapper;
use MethorZ\Dto\Tests\Fixtures\CastTargetsDto;
use MethorZ\Dto\Tests\Fixtures\IntFieldsDto;
use MethorZ\Dto\Tests\Fixtures\OwnedResourceDto;
use MethorZ\Dto\Tests\Fixtures\SimpleRequestDto;
use MethorZ\Dto\Tests\Fixtures\StrictScalarsDto;
use MethorZ\Dto\Tests\Fixtures\TestDtoWithId;
use MethorZ\Dto\Tests\Fixtures\UnionTypeDto;
use MethorZ\Dto\Validator\SymfonyValidatorAdapter;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\Uuid;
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
        $this->mapper->map($this->missingClass(), $request);
    }

    public function testRouteParametersAreMappedToDto(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getHeaderLine')->willReturn('');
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
        $request->method('getHeaderLine')->willReturn('');
        $request->method('getParsedBody')->willReturn([]);
        $request->method('getQueryParams')->willReturn(['id' => 'query-id']);
        $request->method('getAttributes')->willReturn(['id' => 'route-id']);

        $dto = $this->mapper->map(TestDtoWithId::class, $request);

        $this->assertSame('route-id', $dto->id);
    }

    public function testPsr7InternalAttributesAreExcluded(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getHeaderLine')->willReturn('');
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

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testAttributesWithoutAMatchingParameterAreIgnored(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getHeaderLine')->willReturn('');
        $request->method('getParsedBody')->willReturn([]);
        $request->method('getQueryParams')->willReturn([]);
        $request->method('getAttributes')->willReturn([
            'id' => '123',
            'object' => new \stdClass(),
            'array' => ['key' => 'value'],
        ]);

        $dto = $this->mapper->map(TestDtoWithId::class, $request);

        // Only 'id' matches a constructor parameter
        $this->assertSame('123', $dto->id);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function clientValueForAttributeProvider(): iterable
    {
        yield 'null attribute, body value' => [['userId' => null], ['name' => 'n', 'userId' => 'attacker']];
        yield 'null attribute, query value' => [['userId' => null], ['name' => 'n']];
    }

    /**
     * A null attribute (e.g. an auth middleware that found no user) still wins
     *
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $body
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    #[DataProvider('clientValueForAttributeProvider')]
    public function testNullAttributeIsNotReplacedByClientInput(array $attributes, array $body): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn($body);
        $request->method('getQueryParams')->willReturn(['userId' => 'attacker']);
        $request->method('getAttributes')->willReturn($attributes);

        $dto = $this->mapper->map(OwnedResourceDto::class, $request);

        $this->assertNull($dto->userId);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     * @throws \Ramsey\Uuid\Exception\InvalidArgumentException
     */
    public function testObjectAttributeIsNotReplacedByClientInput(): void
    {
        $owner = Uuid::fromString('550e8400-e29b-41d4-a716-446655440000');
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn(
            ['name' => 'n', 'ownerId' => '6ba7b810-9dad-11d1-80b4-00c04fd430c8'],
        );
        $request->method('getQueryParams')->willReturn([]);
        $request->method('getAttributes')->willReturn(['ownerId' => $owner]);

        $dto = $this->mapper->map(OwnedResourceDto::class, $request);

        $this->assertSame($owner, $dto->ownerId);
    }

    /**
     * An attribute whose value does not fit the parameter fails mapping
     * instead of letting the client value through
     *
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     * @throws MappingException
     */
    public function testArrayAttributeIsNotReplacedByClientInput(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn(['name' => 'n', 'userId' => 'attacker']);
        $request->method('getQueryParams')->willReturn([]);
        $request->method('getAttributes')->willReturn(['userId' => ['id' => 'real-user']]);

        $this->expectException(MappingException::class);
        $this->mapper->map(OwnedResourceDto::class, $request);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedJsonProvider(): iterable
    {
        yield 'truncated object' => ['{"name":'];
        yield 'trailing comma' => ['{"name": "n",}'];
        yield 'not JSON at all' => ['name=n'];
        yield 'invalid UTF-8' => ["{\"name\": \"\xB1\"}"];
    }

    /**
     * @throws ValidationException
     */
    #[DataProvider('malformedJsonProvider')]
    public function testMalformedJsonBodyIsRejected(string $body): void
    {
        $request = (new ServerRequest('POST', '/items', ['Content-Type' => 'application/json'], $body))
            ->withQueryParams(['name' => 'from-query']);

        try {
            $this->mapper->map(TestDtoWithId::class, $request->withQueryParams(['id' => 'from-query']));
            $this->fail('Expected MappingException');
        } catch (MappingException $e) {
            $this->assertSame('Request body is not valid JSON', $e->getMessage());
            $this->assertInstanceOf(\JsonException::class, $e->getPrevious());
        }
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     */
    public function testEmptyAndWhitespaceJsonBodiesAreTreatedAsNoBody(): void
    {
        foreach (['', " \n", 'null', '{}'] as $body) {
            $request = (new ServerRequest('POST', '/items', ['Content-Type' => 'application/json'], $body))
                ->withQueryParams(['id' => 'from-query']);

            $this->assertSame('from-query', $this->mapper->map(TestDtoWithId::class, $request)->id);
        }
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     */
    public function testValidJsonBodyIsMapped(): void
    {
        $request = new ServerRequest('POST', '/items', ['Content-Type' => 'application/json'], '{"id": "from-json"}');

        $this->assertSame('from-json', $this->mapper->map(TestDtoWithId::class, $request)->id);
    }

    /**
     * A TypeError from the constructor names the DTO class and the file path;
     * neither may reach the message a client can see
     *
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testConstructorTypeErrorIsNotExposedInTheMessage(): void
    {
        try {
            $this->mapper->map(UnionTypeDto::class, $this->createBodyRequest(['value' => ['a']]));
            $this->fail('Expected MappingException');
        } catch (MappingException $e) {
            $this->assertSame('The request could not be mapped to the expected input', $e->getMessage());
            $this->assertSame($e->getMessage(), $e->getClientMessage());
            $this->assertStringNotContainsString(UnionTypeDto::class, $e->getMessage());
            $this->assertInstanceOf(\TypeError::class, $e->getPrevious());
        }
    }

    /**
     * The DTO is instantiated in strict mode: no weak coercion of true to 1
     *
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     * @throws MappingException
     */
    public function testBoolIsNotCoercedIntoAUnionTypeWithoutCaster(): void
    {
        $this->expectException(MappingException::class);
        $this->mapper->map(UnionTypeDto::class, $this->createBodyRequest(['value' => true]));
    }

    /**
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testMissingParameterMessageDoesNotNameTheDtoClass(): void
    {
        try {
            $this->mapper->map(OwnedResourceDto::class, $this->createBodyRequest([]));
            $this->fail('Expected MappingException');
        } catch (MappingException $e) {
            $this->assertSame('Required parameter "name" is missing from request', $e->getMessage());
            $this->assertSame('name', $e->getParameterPath());
            $this->assertStringNotContainsString(OwnedResourceDto::class, $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function rejectedScalarBodyProvider(): iterable
    {
        $valid = ['name' => 'n', 'ratio' => 1.5, 'active' => true, 'tags' => []];

        yield 'null for string' => [['name' => null] + $valid];
        yield 'array for string' => [['name' => ['x']] + $valid];
        yield 'bool for string' => [['name' => true] + $valid];
        yield 'null for float' => [['ratio' => null] + $valid];
        yield 'overflowing float string' => [['ratio' => '1e999'] + $valid];
        yield 'non-numeric float' => [['ratio' => 'abc'] + $valid];
        yield 'array for bool' => [['active' => ['x']] + $valid];
        yield 'null for bool' => [['active' => null] + $valid];
        yield 'unknown bool string' => [['active' => 'yes'] + $valid];
        yield 'empty bool string' => [['active' => ''] + $valid];
        yield 'string for array' => [['tags' => 'x'] + $valid];
    }

    /**
     * @param array<string, mixed> $body
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     * @throws MappingException
     */
    #[DataProvider('rejectedScalarBodyProvider')]
    public function testScalarValuesOfTheWrongTypeAreRejected(array $body): void
    {
        $this->expectException(MappingException::class);
        $this->mapper->map(StrictScalarsDto::class, $this->createBodyRequest($body));
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testQueryStringScalarsAreStillCoerced(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getHeaderLine')->willReturn('');
        $request->method('getParsedBody')->willReturn([]);
        $request->method('getAttributes')->willReturn([]);
        $request->method('getQueryParams')->willReturn(
            ['name' => 'n', 'ratio' => '2.5', 'active' => 'false', 'tags' => ['a']],
        );

        $dto = $this->mapper->map(StrictScalarsDto::class, $request);

        $this->assertSame(2.5, $dto->ratio);
        $this->assertFalse($dto->active);
        $this->assertSame(['a'], $dto->tags);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testIntegerQueryParameterIsMapped(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getHeaderLine')->willReturn('');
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
            $this->assertSame(sprintf('Invalid value for parameter "%s"', $parameterPath), $e->getMessage());
            $this->assertSame(ltrim($parameterPath, '$'), $e->getParameterPath());
            $previous = $e->getPrevious();
            $this->assertInstanceOf(CastException::class, $previous);
            $this->assertStringContainsString(
                sprintf('Cannot cast parameter "%s": ', $parameterPath),
                $previous->getMessage(),
            );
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
            // The message a client may see names the parameter only; the reason stays in the chain
            $this->assertSame('Invalid value for parameter "$amount"', $e->getMessage());
            $this->assertStringNotContainsString(CastTargetsDto::class, $e->getMessage());

            $parameterException = $e->getPrevious();
            $this->assertInstanceOf(CastException::class, $parameterException);
            $this->assertSame(
                'Cannot cast parameter "$amount": '
                . 'Cannot cast value of type "string" to "int": Value is not an integer',
                $parameterException->getMessage(),
            );
            $original = $parameterException->getPrevious();
            $this->assertInstanceOf(CastException::class, $original);
            $this->assertSame(
                'Cannot cast value of type "string" to "int": Value is not an integer',
                $original->getMessage(),
            );
        }
    }

    /**
     * A non-numeric string for a float parameter fails in the caster, which names the parameter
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
            $this->assertSame('Invalid value for parameter "$price"', $e->getMessage());
            $this->assertInstanceOf(CastException::class, $e->getPrevious());
        }
    }

    /**
     * @param array<string, mixed> $body
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    private function createBodyRequest(array $body): ServerRequestInterface
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getHeaderLine')->willReturn('');
        $request->method('getParsedBody')->willReturn($body);
        $request->method('getAttributes')->willReturn([]);
        $request->method('getQueryParams')->willReturn([]);

        return $request;
    }

    /**
     * @return class-string
     */
    private function missingClass(): string
    {
        /** @var class-string $class */
        $class = 'Missing\\Dto' . bin2hex(random_bytes(4));

        return $class;
    }
}
