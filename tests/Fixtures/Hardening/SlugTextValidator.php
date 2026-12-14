<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Hardening;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

use function preg_match;
use function trim;

/**
 * Validator fixture written for strings only: trim() fails with a TypeError for an array
 */
final class SlugTextValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if ($constraint instanceof SlugText && preg_match('/^[a-z0-9-]*$/', trim($value)) !== 1) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
