<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Support;

use Psr\Container\ContainerInterface;

/**
 * Minimal PSR-11 container for tests: entries are ready-made services
 */
final class ArrayContainer implements ContainerInterface
{
    /**
     * @param array<string, mixed> $services
     */
    public function __construct(
        private readonly array $services,
    ) {
    }

    public function get(string $id): mixed
    {
        if (! $this->has($id)) {
            throw new ServiceNotFoundException('Service not found: ' . $id);
        }

        return $this->services[$id];
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->services);
    }
}
