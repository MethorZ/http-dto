<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Attribute;

use Attribute;
use MethorZ\Dto\Attribute\MapRequestTo;
use MethorZ\Dto\Tests\Fixtures\Handler\TestMappedPipelineHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestRequestDto;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class MapRequestToTest extends TestCase
{
    public function testAttributeNameDefaultsToDto(): void
    {
        $attribute = new MapRequestTo(TestRequestDto::class);

        $this->assertSame(TestRequestDto::class, $attribute->dtoClass);
        $this->assertSame('dto', $attribute->attributeName);
    }

    public function testReadsFromAHandlerClass(): void
    {
        $attributes = (new ReflectionClass(TestMappedPipelineHandler::class))->getAttributes(MapRequestTo::class);

        $this->assertCount(1, $attributes);
        $instance = $attributes[0]->newInstance();
        $this->assertSame(TestRequestDto::class, $instance->dtoClass);
        $this->assertSame('payload', $instance->attributeName);
    }

    public function testTargetsClassesOnly(): void
    {
        $attribute = (new ReflectionClass(MapRequestTo::class))->getAttributes(Attribute::class)[0]->newInstance();

        $this->assertSame(Attribute::TARGET_CLASS, $attribute->flags);
    }
}
