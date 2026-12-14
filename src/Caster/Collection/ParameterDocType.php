<?php

declare(strict_types=1);

namespace MethorZ\Dto\Caster\Collection;

use ReflectionParameter;

use function count;
use function ctype_space;
use function in_array;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function preg_replace;
use function sprintf;
use function strlen;
use function substr;

use const PREG_OFFSET_CAPTURE;

/**
 * Finds and parses the PHPDoc type of a parameter
 *
 * Looks, in this order, at:
 * 1. "@phpstan-param", "@psalm-param" and "@param <type> $name" in the docblock
 *    of the declaring function or constructor
 * 2. "@phpstan-var", "@psalm-var" and "@var <type>" on the promoted property
 * 3. the single "@var <type>" of the declaring function's docblock (the
 *    legacy form); ignored when that docblock has more than one @var tag
 *
 * @internal
 */
final class ParameterDocType
{
    private const array PARAM_TAGS = ['phpstan-param', 'psalm-param', 'param'];
    private const array VAR_TAGS = ['phpstan-var', 'psalm-var', 'var'];

    /**
     * The parsed type, or null when no docblock declares one
     *
     * A declaration that names the parameter but cannot be read, and more than
     * one unnamed "@var" tag in the declaring function's docblock, give an
     * invalid type so that casting fails closed instead of skipping item checks.
     */
    public static function forParameter(ReflectionParameter $parameter): ?DocType
    {
        $type = self::findTypeText($parameter);

        if ($type instanceof DocType) {
            return $type;
        }

        return $type === null ? null : DocTypeParser::parse($type, self::nameContext($parameter));
    }

    /**
     * Normalised doc comment of the property a promoted parameter declares
     */
    private static function promotedPropertyDoc(ReflectionParameter $parameter): string
    {
        if (! $parameter->isPromoted()) {
            return '';
        }

        foreach ($parameter->getDeclaringClass()?->getProperties() ?? [] as $property) {
            if ($property->getName() === $parameter->getName()) {
                return self::normalise($property->getDocComment());
            }
        }

        return '';
    }

    private static function findTypeText(ReflectionParameter $parameter): string|DocType|null
    {
        $name = $parameter->getName();
        $functionDoc = self::normalise($parameter->getDeclaringFunction()->getDocComment());
        $propertyDoc = self::promotedPropertyDoc($parameter);

        $type = self::findFirstTag($functionDoc, self::PARAM_TAGS, $name, true)
            ?? self::findFirstTag($propertyDoc, self::VAR_TAGS, $name, false)
            ?? self::findFirstTag($functionDoc, self::VAR_TAGS, $name, true)
            ?? self::singleUnnamedVar($functionDoc, $name);

        if ($type === null && (self::mentions($functionDoc, $name) || self::mentions($propertyDoc, $name))) {
            return DocType::invalid(sprintf('Unreadable PHPDoc type for parameter $%s', $name));
        }

        return $type;
    }

    /**
     * Type text of the first of $tags that matches
     *
     * @param list<string> $tags
     */
    private static function findFirstTag(string $doc, array $tags, string $name, bool $nameRequired): ?string
    {
        foreach ($tags as $tag) {
            $type = self::findTag($doc, $tag, $name, $nameRequired);

            if ($type !== null) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Type of the only unnamed "@var" tag (legacy form); invalid when there are several
     */
    private static function singleUnnamedVar(string $doc, string $name): string|DocType|null
    {
        $types = [];

        foreach (self::VAR_TAGS as $tag) {
            foreach (self::tagTypes($doc, $tag) as [$type, $rest]) {
                if (preg_match('/^\s*&?\s*(?:\.\.\.)?\s*\$/', $rest) !== 1) {
                    $types[] = $type;
                }
            }
        }

        return match (count($types)) {
            0 => null,
            1 => $types[0],
            default => DocType::invalid(sprintf('Several unnamed @var tags; name the one for $%s', $name)),
        };
    }

    /**
     * Whether a param or var tag of the docblock mentions $name
     */
    private static function mentions(string $doc, string $name): bool
    {
        $pattern = '/@(?:phpstan-|psalm-)?(?:param|var)\b[^@]*?\$' . preg_quote($name, '/')
            . '(?![A-Za-z0-9_\x80-\xff])/';

        return preg_match($pattern, $doc) === 1;
    }

    private static function nameContext(ReflectionParameter $parameter): NameContext
    {
        $function = $parameter->getDeclaringFunction();
        $class = $parameter->getDeclaringClass();
        $file = $function->getFileName();
        $line = $function->getStartLine();

        return new NameContext(
            $class !== null ? $class->getNamespaceName() : $function->getNamespaceName(),
            $file === false || $line === false ? [] : ImportReader::importsAt($file, $line),
            $class?->getName(),
        );
    }

    /**
     * Docblock text without the comment delimiters and leading asterisks
     */
    private static function normalise(string|false $docComment): string
    {
        if ($docComment === false) {
            return '';
        }

        return (string) preg_replace(['#^/\*\*#', '#\*/$#', '#^[ \t]*\*(?!/)#m'], '', $docComment);
    }

    /**
     * Type text of the first matching tag
     *
     * A tag that names a variable must name $name; a tag without a variable
     * counts only when $nameRequired is false.
     */
    private static function findTag(string $doc, string $tag, string $name, bool $nameRequired): ?string
    {
        $quotedName = preg_quote($name, '/');

        foreach (self::tagTypes($doc, $tag) as [$type, $rest]) {
            if (preg_match('/^\s*&?\s*(?:\.\.\.)?\s*\$' . $quotedName . '(?![A-Za-z0-9_\x80-\xff])/', $rest) === 1) {
                return $type;
            }

            if (! $nameRequired && preg_match('/^\s*&?\s*(?:\.\.\.)?\s*\$/', $rest) !== 1) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Type text and the text after it, for each occurrence of the tag
     *
     * @return list<array{string, string}>
     */
    private static function tagTypes(string $doc, string $tag): array
    {
        if (preg_match_all('/@' . preg_quote($tag, '/') . '(?=\s)/', $doc, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return [];
        }

        $found = [];

        foreach ($matches[0] as [$text, $offset]) {
            $start = $offset + strlen($text);
            $type = self::readType($doc, $start);

            if ($type !== '') {
                $found[] = [$type, substr($doc, self::typeEnd($doc, $start))];
            }
        }

        return $found;
    }

    private static function readType(string $doc, int $start): string
    {
        $end = self::typeEnd($doc, $start);
        $offset = $start;

        while ($offset < $end && ctype_space($doc[$offset])) {
            $offset++;
        }

        return substr($doc, $offset, $end - $offset);
    }

    /**
     * Offset after the type that starts at $start: the first whitespace outside
     * of <...>, (...), {...} and [...] once the type has begun, unless the
     * whitespace surrounds a "|" (as in "list<Item> | null")
     */
    private static function typeEnd(string $doc, int $start): int
    {
        $length = strlen($doc);
        $offset = self::skipSpace($doc, $start);
        $depth = 0;

        for (; $offset < $length; $offset++) {
            $char = $doc[$offset];

            if (in_array($char, ['<', '(', '{', '['], true)) {
                $depth++;
            } elseif (in_array($char, ['>', ')', '}', ']'], true)) {
                $depth--;
            } elseif ($depth <= 0 && ctype_space($char)) {
                $next = self::skipSpace($doc, $offset);

                if ($doc[$offset - 1] !== '|' && ($doc[$next] ?? '') !== '|') {
                    break;
                }

                $offset = $next - 1;
            }
        }

        return $offset;
    }

    private static function skipSpace(string $doc, int $offset): int
    {
        $length = strlen($doc);

        while ($offset < $length && ctype_space($doc[$offset])) {
            $offset++;
        }

        return $offset;
    }
}
