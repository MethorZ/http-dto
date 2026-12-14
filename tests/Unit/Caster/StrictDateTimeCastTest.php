<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Caster;

use DateTimeImmutable;
use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Caster\DateTimeCaster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Date strings must be ISO-8601; relative formats and overflowing dates throw
 */
final class StrictDateTimeCastTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedProvider(): iterable
    {
        yield 'date' => ['2026-12-14', '2026-12-14T00:00:00'];
        yield 'minutes' => ['2026-12-14T10:30', '2026-12-14T10:30:00'];
        yield 'seconds utc' => ['2026-12-14T10:30:15Z', '2026-12-14T10:30:15'];
        yield 'offset' => ['2026-12-14T10:30:15+02:00', '2026-12-14T10:30:15'];
        yield 'compact offset' => ['2026-12-14T10:30:15+0200', '2026-12-14T10:30:15'];
        yield 'fraction' => ['2026-12-14T10:30:15.123456Z', '2026-12-14T10:30:15'];
        yield 'leap day' => ['2028-02-29', '2028-02-29T00:00:00'];
    }

    /**
     * @throws CastException
     */
    #[DataProvider('acceptedProvider')]
    public function testAcceptsIso8601(string $value, string $expected): void
    {
        $result = DateTimeCaster::castToDateTime($value);

        $this->assertInstanceOf(DateTimeImmutable::class, $result);
        $this->assertSame($expected, $result->format('Y-m-d\TH:i:s'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function rejectedProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'now' => ['now'];
        yield 'tomorrow' => ['tomorrow'];
        yield 'relative' => ['+1 day'];
        yield 'timestamp string' => ['@1700000000'];
        yield 'digit string' => ['1700000000'];
        yield 'overflowing day' => ['2026-02-30'];
        yield 'overflowing month' => ['2026-13-01'];
        yield 'overflowing hour' => ['2026-12-14T24:00'];
        yield 'space separator' => ['2026-12-14 10:00:00'];
        yield 'trailing text' => ['2026-12-14T10:00:00Z tomorrow'];
        yield 'trailing newline' => ["2026-12-14\n"];
        yield 'null' => [null];
        yield 'bool' => [true];
        yield 'float' => [1.5];
        yield 'array' => [['2026-12-14']];
    }

    /**
     * @throws CastException
     */
    #[DataProvider('rejectedProvider')]
    public function testRejectsEverythingElse(mixed $value): void
    {
        $this->expectException(CastException::class);
        DateTimeCaster::castToDateTime($value);
    }

    /**
     * @throws CastException
     */
    public function testKeepsIntegerTimestamps(): void
    {
        $this->assertSame(1700000000, DateTimeCaster::castToDateTime(1700000000)->getTimestamp());
    }
}
