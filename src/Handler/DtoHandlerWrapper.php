<?php

declare(strict_types=1);

namespace MethorZ\Dto\Handler;

use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Exception\ValidationException;
use MethorZ\Dto\RequestDtoMapperInterface;
use MethorZ\Dto\Response\JsonResponseFactory;
use MethorZ\Dto\Response\JsonSerializableDto;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionException;

/**
 * PSR-15 wrapper for DtoHandlerInterface handlers
 *
 * This wrapper makes DTO handlers compatible with standard PSR-15 middleware
 * pipelines by:
 * 1. Automatically extracting the DTO class from the handler's __invoke() type hint
 * 2. Mapping and validating the request to a DTO
 * 3. Calling the handler with the validated DTO
 * 4. Auto-serializing JsonSerializableDto responses to JSON
 * 5. Passing through raw ResponseInterface responses unchanged (e.g. binary file downloads)
 * 6. Handling validation/mapping errors with custom error responses
 *
 * This eliminates the need for handlers to implement RequestHandlerInterface
 * themselves, making them cleaner and more focused on business logic.
 */
final readonly class DtoHandlerWrapper implements RequestHandlerInterface
{
    /**
     * @param DtoHandlerInterface $dtoHandler The DTO handler to wrap
     * @param RequestDtoMapperInterface $dtoMapper Maps requests to DTOs
     * @param JsonResponseFactory $jsonResponseFactory Creates JSON responses
     * @param callable(ValidationException|MappingException): ResponseInterface $errorHandler
     *        Converts exceptions to responses
     */
    public function __construct(
        private DtoHandlerInterface $dtoHandler,
        private RequestDtoMapperInterface $dtoMapper,
        private JsonResponseFactory $jsonResponseFactory,
        private mixed $errorHandler,
    ) {
    }

    /**
     * Handle the request by extracting DTO, validating, and calling the handler
     *
     * @throws \InvalidArgumentException
     * @throws \JsonException
     * @throws \UnexpectedValueException
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            // Extract DTO class from handler's __invoke() type hint
            $dtoClass = DtoHandlerInvoker::resolveDtoClass($this->dtoHandler);

            // Map and validate request → DTO
            $dto = $this->dtoMapper->map($dtoClass, $request);

            // Call handler with validated DTO
            $response = DtoHandlerInvoker::invoke($this->dtoHandler, $request, $dto);

            // If handler returned a DTO, serialize it to JSON
            if ($response instanceof JsonSerializableDto) {
                return $this->jsonResponseFactory->fromDto($response);
            }

            // Pass through raw ResponseInterface (e.g. binary file downloads) unchanged
            return $response;
        } catch (ValidationException | MappingException $e) {
            // Convert exception to error response
            return ($this->errorHandler)($e);
        } catch (ReflectionException $e) {
            // Reflection failed - this shouldn't happen in production
            return ($this->errorHandler)(
                new MappingException(
                    'Failed to analyze handler signature: ' . $e->getMessage(),
                    0,
                    $e,
                ),
            );
        }
    }
}
