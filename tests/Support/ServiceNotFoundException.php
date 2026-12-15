<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Support;

use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;

final class ServiceNotFoundException extends RuntimeException implements NotFoundExceptionInterface
{
}
