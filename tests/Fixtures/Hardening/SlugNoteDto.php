<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Fixtures\Hardening;

/**
 * DTO fixture whose custom string constraint fails with a TypeError for non-string input
 */
final readonly class SlugNoteDto
{
    public function __construct(
        #[SlugText]
        public mixed $note = 'x',
    ) {
    }
}
