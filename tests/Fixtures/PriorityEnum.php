<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures;

/**
 * Example int-backed enum for testing
 */
enum PriorityEnum: int
{
    case LOW = 1;
    case HIGH = 2;
}
