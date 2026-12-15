<?php

declare(strict_types=1);

namespace MethorZ\Dto\Middleware;

use MethorZ\Dto\Attribute\MapRequestTo;
use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Exception\ValidationException;
use MethorZ\Dto\Handler\DtoHandlerInterface;
use MethorZ\Dto\Handler\DtoHandlerInvoker;
use MethorZ\Dto\RequestDtoMapperInterface;
use MethorZ\Dto\Response\JsonResponseFactory;
use MethorZ\Dto\Response\JsonSerializableDto;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionClass;
use ReflectionException;

/**
 * Middleware that automatically injects DTOs as parameters to handler's __invoke() method
 *
 * For handlers implementing DtoHandlerInterface, this middleware:
 * 1. Inspects the __invoke() method signature
 * 2. Determines which DTO class is needed (from type hint or #[MapRequestTo] attribute)
 * 3. Maps and validates the request to that DTO
 * 4. Calls __invoke() with the DTO as a parameter
 * 5. Auto-serializes JsonSerializableDto responses to JSON and passes a returned
 *    ResponseInterface through unchanged
 *
 * This allows handlers to receive DTOs directly as typed parameters.
 */
final readonly class DtoParameterInjectionMiddleware implements MiddlewareInterface
{
    /**
     * @param RequestDtoMapperInterface $dtoMapper Maps requests to DTOs
     * @param JsonResponseFactory $jsonResponseFactory Creates JSON responses
     * @param callable(ValidationException|MappingException): ResponseInterface $errorHandler
     */
    public function __construct(
        private RequestDtoMapperInterface $dtoMapper,
        private JsonResponseFactory $jsonResponseFactory,
        private mixed $errorHandler,
    ) {
    }

    /**
     * @throws \InvalidArgumentException
     * @throws \JsonException
     * @throws \UnexpectedValueException
     */
    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        // Only process handlers that implement DtoHandlerInterface
        if (!$handler instanceof DtoHandlerInterface) {
            return $handler->handle($request);
        }

        try {
            // Get the DTO class from the handler's __invoke() type hint or attribute
            $dtoClass = $this->extractDtoClass($handler);

            // Map and validate request → DTO
            $dto = $this->dtoMapper->map($dtoClass, $request);

            $response = DtoHandlerInvoker::invoke($handler, $request, $dto);

            // Auto-serialize JsonSerializableDto responses
            if ($response instanceof JsonSerializableDto) {
                return $this->jsonResponseFactory->fromDto($response);
            }

            // Pass through a raw ResponseInterface (e.g. a file download) unchanged
            return $response;
        } catch (ValidationException | MappingException $e) {
            return ($this->errorHandler)($e);
        } catch (ReflectionException $e) {
            return ($this->errorHandler)(
                new MappingException(
                    'Failed to analyze handler signature: ' . $e->getMessage(),
                    0,
                    $e,
                ),
            );
        }
    }

    /**
     * Find the DTO class: the #[MapRequestTo] attribute on the handler class
     * takes precedence over the type hint of the second __invoke() parameter
     *
     * @return class-string
     * @throws MappingException If handler is improperly configured
     * @throws ReflectionException
     */
    private function extractDtoClass(DtoHandlerInterface $handler): string
    {
        $attributes = (new ReflectionClass($handler))->getAttributes(MapRequestTo::class);

        if ($attributes !== []) {
            return $attributes[0]->newInstance()->dtoClass;
        }

        return DtoHandlerInvoker::resolveDtoClass($handler);
    }
}
