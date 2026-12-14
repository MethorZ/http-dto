<?php

declare(strict_types=1);

namespace MethorZ\Dto\Caster\Collection;

/**
 * A type parsed from a PHPDoc tag of a collection parameter
 *
 * Kinds:
 * - scalar: int, string, float, bool, mixed or array-key
 * - class: a class, interface or enum that exists (name is the resolved class)
 * - collection: array or list with an item type and optional key type
 * - shape: an array shape (array{...}), only checked to be an array
 * - null: the "null" member of a union, folded into "nullable" by the parser
 * - invalid: a type that cannot be checked; casting fails closed
 *
 * @internal
 */
final readonly class DocType
{
    public const string SCALAR = 'scalar';
    public const string CLASS_TYPE = 'class';
    public const string COLLECTION = 'collection';
    public const string SHAPE = 'shape';
    public const string NULL = 'null';
    public const string INVALID = 'invalid';

    /**
     * @param 'int'|'string'|null $keyType
     */
    private function __construct(
        public string $kind,
        public string $name = '',
        public bool $nullable = false,
        public ?DocType $item = null,
        public ?string $keyType = null,
        public bool $list = false,
        public bool $nonEmpty = false,
    ) {
    }

    public static function scalar(string $name): self
    {
        return new self(self::SCALAR, $name);
    }

    public static function class(string $className): self
    {
        return new self(self::CLASS_TYPE, $className);
    }

    /**
     * @param 'int'|'string'|null $keyType
     */
    public static function collection(
        DocType $item,
        ?string $keyType = null,
        bool $list = false,
        bool $nonEmpty = false,
    ): self {
        return new self(self::COLLECTION, 'array', false, $item, $keyType, $list, $nonEmpty);
    }

    public static function shape(): self
    {
        return new self(self::SHAPE, 'array');
    }

    public static function null(): self
    {
        return new self(self::NULL, 'null', true);
    }

    public static function invalid(string $reason): self
    {
        return new self(self::INVALID, $reason);
    }

    public function withNullable(): self
    {
        return new self(
            $this->kind,
            $this->name,
            true,
            $this->item,
            $this->keyType,
            $this->list,
            $this->nonEmpty,
        );
    }

    public function isCollection(): bool
    {
        return $this->kind === self::COLLECTION || $this->kind === self::SHAPE;
    }

    /**
     * Reason why this type or a nested item type cannot be checked; null when it can
     */
    public function invalidReason(): ?string
    {
        if ($this->kind === self::INVALID) {
            return $this->name;
        }

        return $this->item?->invalidReason();
    }
}
