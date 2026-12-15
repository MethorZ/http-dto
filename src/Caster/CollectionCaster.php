<?php

declare(strict_types=1);

namespace MethorZ\Dto\Caster;

use DateTimeImmutable;
use DateTimeInterface;
use MethorZ\Dto\Caster\Collection\DocType;
use MethorZ\Dto\Caster\Collection\ParameterDocType;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use ReflectionNamedType;
use ReflectionParameter;
use Throwable;

use function array_is_list;
use function class_exists;
use function enum_exists;
use function is_array;
use function is_int;
use function is_string;
use function preg_replace;
use function sprintf;
use function strlen;
use function substr;

/**
 * Casts array parameters using their PHPDoc collection type and checks every item
 *
 * Supported notations (in @param, @phpstan-param, @psalm-param, or @var on a
 * promoted property):
 * - `array<Item>`, `array<int, Item>`, `array<string, Item>`, `Item[]`
 * - `list<Item>`, `non-empty-array<Item>`, `non-empty-list<Item>`
 * - nested collections (`list<list<int>>`) and nullable items (`array<?int>`)
 * - item types: int, string, float, bool, mixed, backed enums,
 *   DateTimeImmutable/DateTimeInterface, UuidInterface and DTO classes
 *
 * Class names resolve like PHP code does: against the "use" imports and the
 * namespace of the file that declares the parameter.
 *
 * Every item is cast strictly; an item of the wrong type throws a
 * CastException naming its key (e.g. "items[2]"). A collection type that
 * cannot be checked (an unknown class, a union of two types) throws as well
 * instead of letting unchecked values through.
 *
 * Example:
 * ```php
 * public function __construct(
 *     /** @var list<OrderItem> *\/
 *     public array $items,
 * ) {}
 * ```
 */
final readonly class CollectionCaster implements CasterInterface
{
    /**
     * Longest part of a client-supplied collection key that is named in an error
     */
    private const int MAX_KEY_LENGTH = 40;

    public function __construct(
        private ?CasterRegistry $registry = null,
        private ?DtoCaster $dtoCaster = null,
    ) {
    }

    /**
     * @throws CastException
     */
    public function cast(mixed $value, ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();

        if ($value === null && $type !== null && $type->allowsNull()) {
            return null;
        }

        $docType = ParameterDocType::forParameter($parameter) ?? DocType::collection(DocType::scalar('mixed'));
        $invalidReason = $docType->invalidReason();

        if ($invalidReason !== null) {
            throw CastException::unsupportedType($invalidReason);
        }

        if (! $docType->isCollection()) {
            throw CastException::unsupportedType(sprintf('"%s" is not a collection type', $docType->name));
        }

        return $this->castValue($value, $docType);
    }

    public function supports(ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();

        if (! $type instanceof ReflectionNamedType || $type->getName() !== 'array') {
            return false;
        }

        return ParameterDocType::forParameter($parameter) !== null;
    }

    /**
     * @throws CastException
     */
    private function castValue(mixed $value, DocType $type): mixed
    {
        if ($value === null && $type->nullable) {
            return null;
        }

        return match ($type->kind) {
            DocType::COLLECTION => $this->castCollection($value, $type),
            DocType::SHAPE => is_array($value)
                ? $value
                : throw CastException::invalidValue('array', $value, 'Expected array'),
            DocType::CLASS_TYPE => $this->castObject($value, $type->name),
            DocType::SCALAR => $this->castScalar($value, $type->name),
            default => throw CastException::unsupportedType($type->name),
        };
    }

    /**
     * @return array<mixed>
     * @throws CastException
     */
    private function castCollection(mixed $value, DocType $type): array
    {
        if (! is_array($value)) {
            throw CastException::invalidValue('array', $value, 'Expected array for collection');
        }

        if ($type->list && ! array_is_list($value)) {
            throw CastException::invalidValue('list', $value, 'Expected a list (keys 0, 1, 2, ...)');
        }

        if ($type->nonEmpty && $value === []) {
            throw CastException::invalidValue('non-empty-array', $value, 'Expected a non-empty array');
        }

        $item = $type->item ?? DocType::scalar('mixed');
        $items = [];

        foreach ($value as $key => $itemValue) {
            try {
                if ($type->keyType === 'int' && ! is_int($key)) {
                    throw CastException::invalidValue('int', $key, 'Expected an integer key');
                }

                $items[$key] = $this->castValue($itemValue, $item);
            } catch (CastException $e) {
                throw CastException::forParameter(self::keySegment($key), $e);
            }
        }

        return $items;
    }

    /**
     * Path segment for an item key, e.g. "[2]" or "[color]"
     *
     * The key comes from the client and ends up in the error message that is
     * shown to the client: cut it and replace everything but letters, digits,
     * "_", "." and "-", so it cannot make the message long or carry markup,
     * quotes or control characters.
     */
    private static function keySegment(int|string $key): string
    {
        if (is_int($key)) {
            return sprintf('[%d]', $key);
        }

        $safe = (string) preg_replace('/[^A-Za-z0-9_.\-]/', '?', substr($key, 0, self::MAX_KEY_LENGTH));

        return sprintf('[%s%s]', $safe, strlen($key) > self::MAX_KEY_LENGTH ? '...' : '');
    }

    /**
     * @throws CastException
     */
    private function castObject(mixed $value, string $className): object
    {
        if ($value instanceof $className) {
            return $value;
        }

        if (enum_exists($className)) {
            return EnumCaster::castToEnum($value, $className);
        }

        if ($className === DateTimeImmutable::class || $className === DateTimeInterface::class) {
            return DateTimeCaster::castToDateTime($value);
        }

        if ($className === UuidInterface::class || $className === Uuid::class) {
            return UuidCaster::castToUuid($value);
        }

        if (! is_array($value)) {
            throw CastException::invalidValue($className, $value, 'Expected array for nested DTO');
        }

        if (! class_exists($className)) {
            throw CastException::unsupportedType($className);
        }

        try {
            return ($this->dtoCaster ?? new DtoCaster($this->registry))->instantiateDto($className, $value);
        } catch (CastException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw CastException::castFailed($className, $value, $e);
        }
    }

    /**
     * @throws CastException
     */
    private function castScalar(mixed $value, string $typeName): mixed
    {
        if ($typeName !== 'array-key') {
            return ScalarCaster::castToType($value, $typeName);
        }

        if (! is_int($value) && ! is_string($value)) {
            throw CastException::invalidValue('array-key', $value, 'Expected int or string');
        }

        return $value;
    }
}
