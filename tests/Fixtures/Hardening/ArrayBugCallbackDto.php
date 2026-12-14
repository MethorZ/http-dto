<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Hardening;

use Symfony\Component\Validator\Constraints as Assert;

use function trim;

/**
 * DTO fixture whose validation callback passes a declared array to a string function
 */
final readonly class ArrayBugCallbackDto
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        public array $tags = [],
    ) {
    }

    #[Assert\Callback]
    public function check(): void
    {
        trim($this->tags);
    }
}
