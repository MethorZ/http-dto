<?php

declare(strict_types=1);

namespace MethorZ\Dto\Middleware;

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
use ReflectionException;

/**
 * Automatic DTO injection middleware
 *
 * This middleware automatically handles DTO mapping, validation, and injection:
 * 1. Detects handlers implementing DtoHandlerInterface
 * 2. Inspects __invoke() signature to determine DTO class from type hint
 * 3. Maps request to DTO
 * 4. Validates DTO
 * 5. Catches validation/mapping exceptions and converts to error responses
 * 6. Injects validated DTO as parameter to handler's __invoke()
 * 7. Auto-serializes JsonSerializableDto responses to JSON and passes a returned
 *    ResponseInterface through unchanged
 *
 * Usage: Just register this one middleware in your pipeline!
 */
final readonly class AutoDtoInjectionMiddleware implements MiddlewareInterface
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
            // Get the DTO class from the handler's __invoke() type hint
            $dtoClass = DtoHandlerInvoker::resolveDtoClass($handler);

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
            // Convert exception to error response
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
}
