<?php

declare(strict_types=1);

namespace MethorZ\Dto\Caster\Collection;

use PhpToken;

use function count;
use function explode;
use function file_get_contents;
use function is_file;
use function preg_match;
use function str_contains;
use function strrchr;
use function strtolower;
use function substr;
use function trim;

use const T_COMMENT;
use const T_CURLY_OPEN;
use const T_DOC_COMMENT;
use const T_DOLLAR_OPEN_CURLY_BRACES;
use const T_NAMESPACE;
use const T_USE;
use const T_WHITESPACE;

/**
 * Reads the class imports ("use" statements) of a PHP file, per namespace block
 *
 * @internal
 */
final class ImportReader
{
    /**
     * File => namespace blocks in file order: start line and imports (lowercase alias => FQCN)
     *
     * @var array<string, list<array{int, array<string, string>}>>
     */
    private static array $cache = [];

    /**
     * Imports in effect at a line of a file
     *
     * @return array<string, string> Lowercase alias => fully qualified name
     */
    public static function importsAt(string $file, int $line): array
    {
        $blocks = self::$cache[$file] ??= self::read($file);
        $imports = [];

        foreach ($blocks as [$startLine, $blockImports]) {
            if ($startLine > $line) {
                break;
            }

            $imports = $blockImports;
        }

        return $imports;
    }

    /**
     * @return list<array{int, array<string, string>}>
     */
    private static function read(string $file): array
    {
        $code = is_file($file) ? file_get_contents($file) : false;

        if ($code === false) {
            return [];
        }

        $tokens = PhpToken::tokenize($code);
        $blocks = [[0, []]];
        $depth = 0;
        $namespaceDepth = 0;
        $tokenCount = count($tokens);

        for ($i = 0; $i < $tokenCount; $i++) {
            $token = $tokens[$i];
            $braceDelta = self::braceDelta($token);

            if ($braceDelta !== 0) {
                $depth += $braceDelta;

                continue;
            }

            if ($token->is(T_NAMESPACE)) {
                $namespaceDepth = self::isBracedNamespace($tokens, $i) ? $depth + 1 : 0;
                $blocks[] = [$token->line, []];

                continue;
            }

            if (! $token->is(T_USE) || $depth !== $namespaceDepth || self::isClosureUse($tokens, $i)) {
                continue;
            }

            $last = count($blocks) - 1;
            $blocks[$last][1] = self::parseUseStatement(self::readStatement($tokens, $i)) + $blocks[$last][1];
        }

        return $blocks;
    }

    private static function braceDelta(PhpToken $token): int
    {
        if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
            return 1;
        }

        return $token->text === '}' ? -1 : 0;
    }

    /**
     * Text of the statement after the token at $index, up to its ";"; moves $index onto the ";"
     *
     * @param array<int, PhpToken> $tokens
     */
    private static function readStatement(array $tokens, int &$index): string
    {
        $statement = '';
        $tokenCount = count($tokens);

        for ($index++; $index < $tokenCount && $tokens[$index]->text !== ';'; $index++) {
            $token = $tokens[$index];
            $statement .= $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]) ? ' ' : $token->text;
        }

        return trim($statement);
    }

    /**
     * A closure "use (...)" clause, as opposed to an import
     *
     * @param array<int, PhpToken> $tokens
     */
    private static function isClosureUse(array $tokens, int $index): bool
    {
        $next = $tokens[$index + 1] ?? null;

        while ($next !== null && $next->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
            $next = $tokens[++$index + 1] ?? null;
        }

        return $next?->text === '(';
    }

    /**
     * @param array<int, PhpToken> $tokens
     */
    private static function isBracedNamespace(array $tokens, int $index): bool
    {
        $count = count($tokens);

        for ($i = $index + 1; $i < $count; $i++) {
            if ($tokens[$i]->text === '{') {
                return true;
            }

            if ($tokens[$i]->text === ';') {
                return false;
            }
        }

        return false;
    }

    /**
     * Class imports of one "use" statement; function and const imports yield none
     *
     * @return array<string, string>
     */
    private static function parseUseStatement(string $statement): array
    {
        if ($statement === '' || preg_match('/^(?:function|const)\b/i', $statement) === 1) {
            return [];
        }

        $prefix = '';
        $items = $statement;

        if (str_contains($statement, '{')) {
            if (preg_match('/^\\\\?([\w\\\\]+?)\\\\?\s*\{(.*)\}$/s', $statement, $matches) !== 1) {
                return [];
            }

            $prefix = $matches[1] . '\\';
            $items = $matches[2];
        }

        $imports = [];

        foreach (explode(',', $items) as $item) {
            $item = trim($item);

            if (preg_match('/^\\\\?([\w\\\\]+)(?:\s+as\s+(\w+))?$/i', $item, $matches) !== 1) {
                continue;
            }

            $name = $prefix . $matches[1];
            $lastSegment = strrchr($name, '\\');
            $alias = $matches[2] ?? ($lastSegment === false ? $name : substr($lastSegment, 1));
            $imports[strtolower($alias)] = $name;
        }

        return $imports;
    }
}
