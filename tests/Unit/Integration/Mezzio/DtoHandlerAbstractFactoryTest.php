<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Integration\Mezzio;

use ArgumentCountError;
use MethorZ\Dto\Factory\DtoHandlerWrapperFactory;
use MethorZ\Dto\Handler\DtoHandlerWrapper;
use MethorZ\Dto\Integration\Mezzio\DtoHandlerAbstractFactory;
use MethorZ\Dto\RequestDtoMapperInterface;
use MethorZ\Dto\Response\JsonResponseFactory;
use MethorZ\Dto\Tests\Fixtures\Handler\Autowire\DependencyA;
use MethorZ\Dto\Tests\Fixtures\Handler\Autowire\DependencyB;
use MethorZ\Dto\Tests\Fixtures\Handler\Autowire\MixedConstructorHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\Autowire\NoConstructorHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\Autowire\RequiredScalarHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestErrorHandler;
use MethorZ\Dto\Tests\Fixtures\Handler\TestRequestDto;
use MethorZ\Dto\Tests\Fixtures\SimpleRequestDto;
use MethorZ\Dto\Tests\Support\ArrayContainer;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;
use stdClass;

final class DtoHandlerAbstractFactoryTest extends TestCase
{
    public function testCanCreateOnlyDtoHandlers(): void
    {
        $factory = new DtoHandlerAbstractFactory();
        $container = new ArrayContainer([]);

        $this->assertTrue($factory->canCreate($container, NoConstructorHandler::class));
        $this->assertFalse($factory->canCreate($container, SimpleRequestDto::class));
        $this->assertFalse($factory->canCreate($container, stdClass::class));
        $this->assertFalse($factory->canCreate($container, 'No\\Such\\Class'));
        $this->assertFalse($factory->canCreate($container, 'dto.error_handler'));
    }

    public function testWrapsAHandlerWithoutConstructor(): void
    {
        $wrapper = (new DtoHandlerAbstractFactory())(
            $this->container(),
            NoConstructorHandler::class,
        );

        $this->assertInstanceOf(DtoHandlerWrapper::class, $wrapper);
        $this->assertSame(204, $wrapper->handle(new ServerRequest('DELETE', '/'))->getStatusCode());
    }

    public function testAutowiresServicesAroundABuiltInParameterByName(): void
    {
        $a = new DependencyA();
        $b = new DependencyB();

        $wrapper = (new DtoHandlerAbstractFactory())(
            $this->container([DependencyA::class => $a, DependencyB::class => $b]),
            MixedConstructorHandler::class,
        );

        $handler = $this->wrappedHandler($wrapper);
        $this->assertInstanceOf(MixedConstructorHandler::class, $handler);
        $this->assertSame($a, $handler->first);
        $this->assertSame(5, $handler->limit);
        $this->assertSame($b, $handler->second);
    }

    public function testOptionalServiceMissingFromTheContainerKeepsItsDefault(): void
    {
        $wrapper = (new DtoHandlerAbstractFactory())(
            $this->container([DependencyA::class => new DependencyA()]),
            MixedConstructorHandler::class,
        );

        $handler = $this->wrappedHandler($wrapper);
        $this->assertInstanceOf(MixedConstructorHandler::class, $handler);
        $this->assertSame(5, $handler->limit);
        $this->assertNull($handler->second);
    }

    public function testBuiltInParameterWithoutDefaultFailsClearly(): void
    {
        $this->expectException(ArgumentCountError::class);

        (new DtoHandlerAbstractFactory())(
            $this->container([DependencyA::class => new DependencyA()]),
            RequiredScalarHandler::class,
        );
    }

    /**
     * @param array<string, mixed> $services
     */
    private function container(array $services = []): ContainerInterface
    {
        $psr17 = new Psr17Factory();
        $mapper = $this->createStub(RequestDtoMapperInterface::class);
        $mapper->method('map')->willReturn(new TestRequestDto());

        return new ArrayContainer([
            DtoHandlerWrapperFactory::class => new DtoHandlerWrapperFactory(
                $mapper,
                new JsonResponseFactory($psr17, $psr17),
                new TestErrorHandler($psr17->createResponse(400)),
            ),
            ...$services,
        ]);
    }

    private function wrappedHandler(object $wrapper): object
    {
        $property = new ReflectionProperty(DtoHandlerWrapper::class, 'dtoHandler');

        $handler = $property->getValue($wrapper);
        $this->assertIsObject($handler);

        return $handler;
    }
}
