<?php

declare(strict_types=1);

namespace MethorZ\Dto\Caster\Collection;

use function class_exists;
use function enum_exists;
use function explode;
use function implode;
use function interface_exists;
use function ltrim;
use function str_starts_with;
use function strtolower;

/**
 * Resolves class names written in a PHPDoc tag the way PHP resolves them in code:
 * against the "use" imports and the namespace of the declaring file
 *
 * @internal
 */
final readonly class NameContext
{
    /**
     * @param array<string, string> $imports Lowercase alias => fully qualified name
     */
    public function __construct(
        private string $namespace,
        private array $imports,
        private ?string $selfClass,
    ) {
    }

    /**
     * The existing class, interface or enum a name refers to; null when there is none
     *
     * Besides the PHP resolution the name is tried as written, so docblocks
     * that spell a fully qualified name without the leading backslash, or a
     * global class without an import, keep working.
     *
     * @return class-string|null
     */
    public function resolve(string $name): ?string
    {
        $lower = strtolower($name);

        if (($lower === 'self' || $lower === 'static') && $this->selfClass !== null) {
            $name = '\\' . $this->selfClass;
        }

        if (str_starts_with($name, '\\')) {
            return self::existing(ltrim($name, '\\'));
        }

        $segments = explode('\\', $name);
        $alias = strtolower($segments[0]);

        if (isset($this->imports[$alias])) {
            $segments[0] = $this->imports[$alias];

            return self::existing(implode('\\', $segments));
        }

        $relative = $this->namespace === '' ? $name : $this->namespace . '\\' . $name;

        return self::existing($relative) ?? self::existing($name);
    }

    /**
     * @return class-string|null
     */
    private static function existing(string $name): ?string
    {
        if ($name === '') {
            return null;
        }

        return class_exists($name) || interface_exists($name) || enum_exists($name) ? $name : null;
    }
}
