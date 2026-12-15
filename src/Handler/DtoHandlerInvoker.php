<?php

declare(strict_types=1);

namespace MethorZ\Dto\Handler;

use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Response\JsonSerializableDto;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionClass;
use ReflectionException;
use ReflectionNamedType;
use UnexpectedValueException;

use function count;
use function get_debug_type;
use function is_callable;
use function sprintf;

/**
 * Reads and calls the __invoke() method of a DtoHandlerInterface implementation
 *
 * Shared by DtoHandlerWrapper and the injection middlewares, so every entry
 * point finds the DTO class and calls the handler in the same way.
 */
final readonly class DtoHandlerInvoker
{
    /**
     * Find the DTO class in the type hint of the second __invoke() parameter
     *
     * @return class-string
     * @throws MappingException If __invoke() is missing or its second parameter has no class type
     * @throws ReflectionException
     */
    public static function resolveDtoClass(DtoHandlerInterface $handler): string
    {
        $reflection = new ReflectionClass($handler);

        if (!$reflection->hasMethod('__invoke')) {
            throw new MappingException(
                sprintf(
                    'DtoHandlerInterface implementation %s must provide an __invoke() method',
                    $handler::class,
                ),
            );
        }

        $parameters = $reflection->getMethod('__invoke')->getParameters();

        // __invoke() must have at least 2 parameters: (ServerRequestInterface $request, DtoClass $dto)
        if (count($parameters) < 2) {
            throw new MappingException(
                sprintf(
                    '%s::__invoke() must have at least 2 parameters: '
                    . '(ServerRequestInterface $request, YourDtoType $dto)',
                    $handler::class,
                ),
            );
        }

        $dtoType = $parameters[1]->getType();

        // Require a type hint (no fallback to PHPDoc)
        if (!$dtoType instanceof ReflectionNamedType || $dtoType->isBuiltin()) {
            $typeName = $dtoType instanceof ReflectionNamedType ? $dtoType->getName() : 'no type';

            throw new MappingException(
                sprintf(
                    'The $dto parameter in %s::__invoke() must have a class type hint. Found: %s',
                    $handler::class,
                    $typeName,
                ),
            );
        }

        /** @var class-string */
        return $dtoType->getName();
    }

    /**
     * Call the handler with the request and the mapped DTO
     *
     * @throws MappingException If __invoke() cannot be called from outside the class
     * @throws UnexpectedValueException If the handler returns neither a response DTO nor a response
     */
    public static function invoke(
        DtoHandlerInterface $handler,
        ServerRequestInterface $request,
        object $dto,
    ): JsonSerializableDto|ResponseInterface {
        if (!is_callable($handler)) {
            throw new MappingException(
                sprintf(
                    'DtoHandlerInterface implementation %s must provide a public __invoke() method',
                    $handler::class,
                ),
            );
        }

        $result = $handler($request, $dto);

        if ($result instanceof JsonSerializableDto || $result instanceof ResponseInterface) {
            return $result;
        }

        throw new UnexpectedValueException(
            sprintf(
                '%s::__invoke() must return a JsonSerializableDto or a ResponseInterface, %s returned',
                $handler::class,
                get_debug_type($result),
            ),
        );
    }
}
