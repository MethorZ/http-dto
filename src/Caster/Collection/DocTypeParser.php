<?php

declare(strict_types=1);

namespace MethorZ\Dto\Caster\Collection;

use function array_filter;
use function array_values;
use function count;
use function ctype_space;
use function in_array;
use function preg_match;
use function sprintf;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;

/**
 * Parses a PHPDoc type such as "list<Item>", "array<int, ?string>",
 * "Item[]|null" or "non-empty-array<string, list<int>>" into a DocType
 *
 * Supported: the scalars int/integer, string, float/double, bool/boolean,
 * mixed and array-key; classes, interfaces and enums (resolved through a
 * NameContext); array, list, non-empty-array and non-empty-list with or
 * without generic arguments; "T[]"; "?T", "T|null" and parentheses; array
 * shapes (array{...}, only checked to be an array). Everything else, such as
 * unions of two non-null types or unknown classes, becomes an invalid type.
 *
 * @internal
 */
final class DocTypeParser
{
    private const array SCALARS = [
        'int' => 'int',
        'integer' => 'int',
        'string' => 'string',
        'float' => 'float',
        'double' => 'float',
        'bool' => 'bool',
        'boolean' => 'bool',
        'mixed' => 'mixed',
        'array-key' => 'array-key',
    ];

    private const array COLLECTIONS = ['array', 'list', 'non-empty-array', 'non-empty-list'];

    private int $position = 0;

    private function __construct(
        private readonly string $type,
        private readonly NameContext $context,
    ) {
    }

    public static function parse(string $type, NameContext $context): DocType
    {
        $parser = new self($type, $context);
        $result = $parser->parseUnion();
        $parser->skipWhitespace();

        if ($parser->position !== strlen($type)) {
            return DocType::invalid(sprintf('Cannot parse type "%s"', $type));
        }

        return $result;
    }

    private function parseUnion(): DocType
    {
        $members = [$this->parseAtom()];

        while ($this->consume('|')) {
            $members[] = $this->parseAtom();
        }

        if (count($members) === 1) {
            return $members[0];
        }

        $nonNull = array_values(
            array_filter($members, static fn (DocType $member): bool => $member->kind !== DocType::NULL),
        );

        if (count($nonNull) !== 1) {
            return DocType::invalid(sprintf('Union type "%s" is not supported', $this->type));
        }

        return $nonNull[0]->withNullable();
    }

    private function parseAtom(): DocType
    {
        $this->skipWhitespace();

        if ($this->consume('?')) {
            return $this->parseAtom()->withNullable();
        }

        if ($this->consume('(')) {
            $inner = $this->parseUnion();

            return $this->consume(')') ? $this->parseArraySuffixes($inner) : $this->invalid();
        }

        $name = $this->readName();

        if ($name === '') {
            return $this->invalid();
        }

        $this->skipWhitespace();

        if ($this->peek() === '{') {
            return $this->parseArraySuffixes($this->skipShape($name));
        }

        $arguments = [];

        if ($this->consume('<')) {
            do {
                $arguments[] = $this->parseUnion();
            } while ($this->consume(','));

            if (! $this->consume('>')) {
                return $this->invalid();
            }
        }

        return $this->parseArraySuffixes($this->buildNamed($name, $arguments));
    }

    /**
     * @param list<DocType> $arguments
     */
    private function buildNamed(string $name, array $arguments): DocType
    {
        $lower = strtolower($name);

        if (in_array($lower, self::COLLECTIONS, true)) {
            return $this->buildCollection($lower, $arguments);
        }

        if ($arguments !== []) {
            return DocType::invalid(sprintf('Generic type "%s" is not supported', $name));
        }

        if ($lower === 'null') {
            return DocType::null();
        }

        if (isset(self::SCALARS[$lower])) {
            return DocType::scalar(self::SCALARS[$lower]);
        }

        $className = $this->context->resolve($name);

        return $className === null
            ? DocType::invalid(sprintf('Unknown type "%s"', $name))
            : DocType::class($className);
    }

    /**
     * @param list<DocType> $arguments
     */
    private function buildCollection(string $name, array $arguments): DocType
    {
        $list = str_ends_with($name, 'list');
        $nonEmpty = str_starts_with($name, 'non-empty-');
        $argumentCount = count($arguments);

        if ($argumentCount === 0) {
            return DocType::collection(DocType::scalar('mixed'), null, $list, $nonEmpty);
        }

        if ($argumentCount === 1) {
            return DocType::collection($arguments[0], null, $list, $nonEmpty);
        }

        if ($list || $argumentCount > 2) {
            return DocType::invalid(sprintf('Too many type arguments for "%s"', $name));
        }

        $key = $arguments[0];

        $isKeyType = $key->kind === DocType::SCALAR
            && ! $key->nullable
            && in_array($key->name, ['int', 'string', 'array-key', 'mixed'], true);

        if (! $isKeyType) {
            return DocType::invalid(sprintf('Unsupported key type in "%s"', $this->type));
        }

        $keyType = match ($key->name) {
            'int' => 'int',
            'string' => 'string',
            default => null,
        };

        return DocType::collection($arguments[1], $keyType, false, $nonEmpty);
    }

    private function parseArraySuffixes(DocType $type): DocType
    {
        while (substr($this->type, $this->position, 2) === '[]') {
            $this->position += 2;
            $type = DocType::collection($type);
        }

        return $type;
    }

    private function skipShape(string $name): DocType
    {
        $depth = 0;
        $length = strlen($this->type);

        for (; $this->position < $length; $this->position++) {
            $char = $this->type[$this->position];

            if ($char === '{') {
                $depth++;
            } elseif ($char === '}' && --$depth === 0) {
                $this->position++;

                return in_array(strtolower($name), self::COLLECTIONS, true)
                    ? DocType::shape()
                    : DocType::invalid(sprintf('Shape of "%s" is not supported', $name));
            }
        }

        return $this->invalid();
    }

    private function readName(): string
    {
        if (preg_match('/\G\\\\?[A-Za-z_][A-Za-z0-9_\\\\-]*/', $this->type, $matches, 0, $this->position) !== 1) {
            return '';
        }

        $this->position += strlen($matches[0]);

        return $matches[0];
    }

    private function consume(string $char): bool
    {
        $this->skipWhitespace();

        if ($this->peek() !== $char) {
            return false;
        }

        $this->position++;

        return true;
    }

    private function peek(): string
    {
        return $this->type[$this->position] ?? '';
    }

    private function skipWhitespace(): void
    {
        while ($this->peek() !== '' && ctype_space($this->peek())) {
            $this->position++;
        }
    }

    private function invalid(): DocType
    {
        // Stop parsing: the trailing-input check in parse() cannot pass any more
        $this->position = strlen($this->type) + 1;

        return DocType::invalid(sprintf('Cannot parse type "%s"', $this->type));
    }
}
