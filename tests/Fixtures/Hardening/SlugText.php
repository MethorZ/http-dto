<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Hardening;

use Attribute;
use Symfony\Component\Validator\Constraint;

/**
 * Custom string constraint fixture; its validator assumes a string value
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class SlugText extends Constraint
{
    public string $message = 'Not a slug';
}
