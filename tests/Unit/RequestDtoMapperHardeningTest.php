<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit;

use LogicException;
use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Exception\ValidationException;
use MethorZ\Dto\RequestDtoMapper;
use MethorZ\Dto\Tests\Fixtures\CollectionTargetsDto;
use MethorZ\Dto\Tests\Fixtures\Hardening\ArrayBugCallbackDto;
use MethorZ\Dto\Tests\Fixtures\Hardening\BrokenDocDto;
use MethorZ\Dto\Tests\Fixtures\Hardening\DateSubclassDto;
use MethorZ\Dto\Tests\Fixtures\Hardening\DeveloperErrorDto;
use MethorZ\Dto\Tests\Fixtures\Hardening\LooseInputDto;
use MethorZ\Dto\Tests\Fixtures\Hardening\SlugNoteDto;
use MethorZ\Dto\Tests\Fixtures\Hardening\SpacedUnionDocDto;
use MethorZ\Dto\Tests\Fixtures\Hardening\TwoNamedVarTagsDto;
use MethorZ\Dto\Tests\Fixtures\Hardening\TypeBugCallbackDto;
use MethorZ\Dto\Tests\Fixtures\Hardening\TwoUnnamedVarTagsDto;
use MethorZ\Dto\Tests\Fixtures\SizedItemDto;
use MethorZ\Dto\Validator\SymfonyValidatorAdapter;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\Validator\Validation;
use TypeError;

use const INF;
use const JSON_THROW_ON_ERROR;

/**
 * Client input that must fail mapping, or must not reach the DTO
 */
final class RequestDtoMapperHardeningTest extends TestCase
{
    private RequestDtoMapper $mapper;

    protected function setUp(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $this->mapper = new RequestDtoMapper(new SymfonyValidatorAdapter($validator));
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     */
    public function testSpacedNullableUnionDocTypeChecksItems(): void
    {
        $dto = $this->mapper->map(SpacedUnionDocDto::class, $this->jsonRequest('{"items":[{"size":"2"}]}'));

        $this->assertIsArray($dto->items);
        $this->assertInstanceOf(SizedItemDto::class, $dto->items[0]);
        $this->assertSame(2, $dto->items[0]->size);

        $this->expectException(MappingException::class);
        $this->mapper->map(SpacedUnionDocDto::class, $this->jsonRequest('{"items":[{"size":"x"}]}'));
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     */
    public function testNullForSpacedNullableUnionStaysNull(): void
    {
        $dto = $this->mapper->map(SpacedUnionDocDto::class, $this->jsonRequest('{"items":null}'));

        $this->assertNull($dto->items);
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function undeterminableCollectionProvider(): iterable
    {
        yield 'unparseable @param naming the parameter' => [BrokenDocDto::class];
        yield 'two unnamed @var tags in the constructor docblock' => [TwoUnnamedVarTagsDto::class];
    }

    /**
     * @param class-string $dtoClass
     * @throws MappingException
     * @throws ValidationException
     */
    #[DataProvider('undeterminableCollectionProvider')]
    public function testUndeterminableCollectionTypeFailsClosed(string $dtoClass): void
    {
        $this->expectException(MappingException::class);
        $this->mapper->map($dtoClass, $this->jsonRequest('{"items":[{"size":1}]}'));
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     */
    public function testNamedVarTagsAreUsedWhateverTheirCount(): void
    {
        $dto = $this->mapper->map(TwoNamedVarTagsDto::class, $this->jsonRequest('{"items":[{"size":1}],"ids":["7"]}'));

        $this->assertInstanceOf(SizedItemDto::class, $dto->items[0]);
        $this->assertSame([7], $dto->ids);

        $this->expectException(MappingException::class);
        $this->mapper->map(TwoNamedVarTagsDto::class, $this->jsonRequest('{"ids":[{"x":1}]}'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongTypeForStringConstraintProvider(): iterable
    {
        yield 'array' => ['{"note":["x"]}'];
        yield 'true' => ['{"note":true}'];
        yield 'false' => ['{"note":false}'];
        yield 'int' => ['{"note":7}'];
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     */
    #[DataProvider('wrongTypeForStringConstraintProvider')]
    public function testTypeErrorInsideValidationOfClientInputIsAMappingFailure(string $json): void
    {
        try {
            $this->mapper->map(SlugNoteDto::class, $this->jsonRequest($json));
            $this->fail('Expected MappingException');
        } catch (MappingException $e) {
            $this->assertSame(MappingException::GENERIC_CLIENT_MESSAGE, $e->getClientMessage());
            $this->assertInstanceOf(\TypeError::class, $e->getPrevious());
        }
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     */
    public function testOtherValidatorExceptionsAreNotHidden(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Bug in the validation callback');
        $this->mapper->map(DeveloperErrorDto::class, $this->jsonRequest('{}'));
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function developerTypeErrorProvider(): iterable
    {
        yield 'given type differs from the client value' => [TypeBugCallbackDto::class, '{"note":["x"]}'];
        yield 'array from a parameter declared as array' => [ArrayBugCallbackDto::class, '{"tags":["a"]}'];
    }

    /**
     * @param class-string $dtoClass
     * @throws MappingException
     * @throws ValidationException
     */
    #[DataProvider('developerTypeErrorProvider')]
    public function testDeveloperTypeErrorsDuringValidationPropagate(string $dtoClass, string $json): void
    {
        $this->expectException(TypeError::class);
        $this->mapper->map($dtoClass, $this->jsonRequest($json));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonFiniteJsonProvider(): iterable
    {
        yield 'mixed' => ['{"any":1e400}'];
        yield 'int|float' => ['{"amount":-1e400}'];
        yield 'nested in mixed' => ['{"any":{"deep":[1e400]}}'];
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     */
    #[DataProvider('nonFiniteJsonProvider')]
    public function testNonFiniteJsonNumbersAreRejected(string $json): void
    {
        try {
            $this->mapper->map(LooseInputDto::class, $this->jsonRequest($json));
            $this->fail('Expected MappingException');
        } catch (MappingException $e) {
            $this->assertSame('Request body contains a number that is out of range', $e->getClientMessage());
        }
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     * @throws \InvalidArgumentException
     */
    public function testNonFiniteNumbersInAParsedBodyAreRejected(): void
    {
        $request = (new ServerRequest('POST', '/'))->withParsedBody(['amount' => INF]);

        $this->expectException(MappingException::class);
        $this->mapper->map(LooseInputDto::class, $request);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     */
    public function testInternalClassesAreNotBuiltFromClientArrays(): void
    {
        $this->expectException(MappingException::class);
        $this->mapper->map(LooseInputDto::class, $this->jsonRequest('{"when":{"datetime":"+1 day"}}'));
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     */
    public function testUserlandSubclassesOfInternalClassesAreNotBuiltFromClientArrays(): void
    {
        $this->expectException(MappingException::class);
        $this->mapper->map(DateSubclassDto::class, $this->jsonRequest('{"when":{"datetime":"+1 day"}}'));
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     */
    public function testExcludedAttributeKeysAreNotTakenFromTheClient(): void
    {
        $request = $this->jsonRequest('{"route":"evil","handler":"evil"}')
            ->withAttribute('route', new \stdClass())
            ->withAttribute('handler', 'App\\Handler');

        $dto = $this->mapper->map(LooseInputDto::class, $request);

        $this->assertSame('default', $dto->route);
        $this->assertNull($dto->handler);
    }

    /**
     * @throws MappingException
     * @throws ValidationException
     */
    public function testParametersNamedLikeExcludedAttributesStillMapWithoutTheAttribute(): void
    {
        $dto = $this->mapper->map(LooseInputDto::class, $this->jsonRequest('{"route":"north"}'));

        $this->assertSame('north', $dto->route);
    }

    public function testCollectionKeyInTheClientMessageIsBoundedAndSanitized(): void
    {
        $key = str_repeat('A', 300) . "\"\n\$<script>";
        $json = json_encode(['tags' => [$key => ['not a string']]], JSON_THROW_ON_ERROR);

        try {
            $this->mapper->map(CollectionTargetsDto::class, $this->jsonRequest($json));
            $this->fail('Expected a MappingException');
        } catch (MappingException $e) {
            $message = $e->getClientMessage();

            $this->assertLessThan(100, strlen($message));
            $this->assertStringStartsWith('Invalid value for parameter "$tags[AAAA', $message);
            $this->assertStringNotContainsString(str_repeat('A', 100), $message);
            $this->assertStringNotContainsString('<script>', $message);
            $this->assertStringNotContainsString("\n", $message);
        }
    }

    public function testShortCollectionKeysAreKept(): void
    {
        try {
            $this->mapper->map(
                CollectionTargetsDto::class,
                $this->jsonRequest('{"tags":{"color-1":["x"]},"ids":[1]}'),
            );
            $this->fail('Expected a MappingException');
        } catch (MappingException $e) {
            $this->assertSame('Invalid value for parameter "$tags[color-1]"', $e->getClientMessage());
        }
    }

    private function jsonRequest(string $json): ServerRequestInterface
    {
        return new ServerRequest('POST', '/', ['Content-Type' => 'application/json'], $json);
    }
}
