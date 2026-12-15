# methorz/http-dto

**Automatic HTTP ↔ DTO conversion with validation for PSR-15 applications**

[![CI](https://github.com/MethorZ/http-dto/actions/workflows/ci.yml/badge.svg)](https://github.com/MethorZ/http-dto/actions/workflows/ci.yml)
[![codecov](https://codecov.io/gh/MethorZ/http-dto/graph/badge.svg)](https://codecov.io/gh/MethorZ/http-dto)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%209-brightgreen.svg)](https://phpstan.org/)
[![PHP Version](https://img.shields.io/badge/php-~8.4.28%20%7C%7C%20~8.5.13%20%7C%7C%20~8.6.0-blue.svg)](https://php.net)
[![License](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)

## What is this?

This package provides **automatic** Data Transfer Object (DTO) handling for PSR-15 middleware applications (Mezzio, Laminas) using the **DtoHandlerWrapper** pattern. It eliminates boilerplate code by:

- 🎯 **Automatically extracting** data from HTTP requests (JSON body, query params, route attributes)
- 🔄 **Automatically mapping** request data to Request DTOs
- ✅ **Automatically validating** Request DTOs using Symfony Validator (optional)
- 🚀 **Automatically injecting** validated DTOs as handler parameters
- 📦 **Automatically serializing** Response DTOs to JSON responses

**Key Innovation**: The `DtoHandlerWrapper` pattern wraps your `DtoHandlerInterface` implementations, handling all DTO concerns without requiring global middleware in your pipeline.

## Installation

```bash
composer require methorz/http-dto:^4.1
```

Upgrading from 3.x: requests that 3.x accepted can fail mapping in 4.0; see
[UPGRADE.md](UPGRADE.md).

## Quick Example

### Before (Manual Boilerplate)

```php
public function handle(ServerRequestInterface $request): ResponseInterface
{
    // 1. Get request body
    $data = $request->getParsedBody();

    // 2. Map to DTO
    $dto = new CreateItemRequest(
        name: $data['name'] ?? '',
        description: $data['description'] ?? ''
    );

    // 3. Validate DTO
    $violations = $this->validator->validate($dto);
    if (count($violations) > 0) {
        return new JsonResponse(['errors' => ...], 422);
    }

    // 4. Execute service
    $result = $this->service->execute($dto);

    // 5. Serialize response
    return new JsonResponse($result->toArray(), 201);
}
```

### After (Automatic! ✨)

```php
public function __invoke(
    ServerRequestInterface $request,
    CreateItemRequest $dto  // ← Automatically mapped, validated, and injected!
): ItemResponse {           // ← Automatically serialized to JSON!
    return $this->service->execute($dto);  // One line! 🎉
}
```

## Features

### 1. Automatic Request → DTO Mapping

Define Request DTOs with Symfony Validator attributes:

```php
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateItemRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Name is required')]
        #[Assert\Length(min: 3, max: 100)]
        public string $name,

        #[Assert\NotBlank(message: 'Description is required')]
        public string $description,
    ) {}
}
```

### 2. Automatic DTO → Response Serialization

Define Response DTOs with `JsonSerializableDto`:

```php
use MethorZ\Dto\Response\JsonSerializableDto;

final readonly class ItemResponse implements JsonSerializableDto
{
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
    ) {}

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
        ];
    }

    public function getStatusCode(): int
    {
        return 201; // Created
    }
}
```

### 3. Handler with Direct DTO Parameters

Implement `DtoHandlerInterface` and use `__invoke()`:

```php
use MethorZ\Dto\Handler\DtoHandlerInterface;

final readonly class CreateItemHandler implements DtoHandlerInterface
{
    public function __construct(
        private CreateItemService $service,
    ) {}

    public function __invoke(
        ServerRequestInterface $request,
        CreateItemRequest $dto  // ← Injected automatically!
    ): ItemResponse {           // ← Serialized automatically!
        return $this->service->execute($dto);
    }

    // PSR-15 compatibility method (not used directly)
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->__invoke($request, new CreateItemRequest('', ''));
    }
}
```

## Setup

### 1. Register the ConfigProvider (Mezzio / Laminas)

`ConfigProvider` registers everything: the mapper, the validator (Symfony Validator when
installed, otherwise no validation), `JsonResponseFactory`, the default `dto.error_handler`,
`DtoHandlerWrapperFactory` and `DtoHandlerAbstractFactory`.

```php
$aggregator = new ConfigAggregator([
    MethorZ\Dto\Integration\Mezzio\ConfigProvider::class,
    // ... other providers
]);
```

`JsonResponseFactory` needs PSR-17 `ResponseFactoryInterface` and `StreamFactoryInterface`
services in your container.

### 2. Use Your Handlers in Routes

`DtoHandlerAbstractFactory` creates every class that implements `DtoHandlerInterface`: it
autowires the constructor from the container and wraps the handler in a `DtoHandlerWrapper`.
List the handler class in the route as usual:

```php
use Item\Application\Handler\CreateItemHandler;

public function getRoutes(): array
{
    return [
        [
            'allowed_methods' => ['POST'],
            'path'            => '/api/v1/items',
            'middleware'      => [
                CreateItemHandler::class, // wrapped automatically
            ],
        ],
    ];
}
```

### Without the Abstract Factory

Other frameworks, or handlers you build yourself, use `DtoHandlerWrapperFactory` directly. It
takes the mapper, the `JsonResponseFactory` and an error handler (a callable that turns a
`ValidationException` or `MappingException` into a response):

```php
use MethorZ\Dto\Factory\DtoHandlerWrapperFactory;
use MethorZ\Dto\RequestDtoMapperInterface;
use MethorZ\Dto\Response\JsonResponseFactory;
use Psr\Container\ContainerInterface;

DtoHandlerWrapperFactory::class => static function (ContainerInterface $container): DtoHandlerWrapperFactory {
    return new DtoHandlerWrapperFactory(
        $container->get(RequestDtoMapperInterface::class),
        $container->get(JsonResponseFactory::class),
        $container->get('dto.error_handler'),
    );
},

// ...then wrap a handler:
$psr15Handler = $wrapperFactory->wrap(new CreateItemHandler($service));
```

### Custom Error Handler (optional)

Override `dto.error_handler` to change the error responses. Send
`getClientMessage()` of a `MappingException`, not `getMessage()`, and log the exception for
the details:

```php
'dto.error_handler' => static fn (): callable => static function (
    ValidationException|MappingException $e,
): ResponseInterface {
    if ($e instanceof ValidationException) {
        return new JsonResponse(['errors' => $e->getErrors()], 422);
    }

    return new JsonResponse(['error' => $e->getClientMessage()], 400);
},
```

## Complete Flow

```
HTTP POST /api/items
    ↓
RouteMiddleware (matches route)
    ↓
DispatchMiddleware
    ↓
DtoHandlerWrapper (wraps CreateItemHandler)
    ├─ Extracts DTO class from handler signature
    ├─ Extracts data from request (JSON body, query params, route attributes)
    ├─ Maps data → CreateItemRequest DTO
    ├─ Validates CreateItemRequest (Symfony Validator)
    ├─ Calls: Handler.__invoke(request, CreateItemRequest)
    │   ├─ Handler calls: service.execute($dto)
    │   └─ Handler returns: ItemResponse (implements JsonSerializableDto)
    ├─ Detects: ItemResponse implements JsonSerializableDto
    ├─ Calls: $response->jsonSerialize()
    ├─ Gets: $response->getStatusCode() → 201
    └─ Returns: JsonResponse(data, 201)
    ↓
HTTP Response: 201 Created
{"id": "...", "name": "...", "description": "..."}
```

**Key Benefits of DtoHandlerWrapper Pattern:**
- ✅ **Single pattern** - One component handles request DTO mapping AND response serialization
- ✅ **Handler-specific** - Only processes requests to DtoHandlerInterface implementations
- ✅ **No middleware overhead** - Doesn't process every request in the pipeline
- ✅ **Cleaner architecture** - Clear separation: middleware for cross-cutting, wrapper for handler-specific
- ✅ **Easy to use** - List the handler class in the route; the abstract factory wraps it

## Request Data and Type Rules

- **Sources:** query parameters, then the parsed body (or the JSON body when the
  `Content-Type` is `application/json`), then route and middleware attributes.
  Attributes always win: a client cannot override a route or authentication
  attribute such as `userId`, whatever its value (including `null`, objects and arrays).
- **Malformed JSON** in a JSON request fails with a `MappingException`
  ("Request body is not valid JSON"); an empty body counts as no data.
- **Strict scalars:** `string` takes strings and integers; `int` takes exact
  integers and integer strings; `float` takes finite numbers and numeric strings
  (`"1e999"` is rejected); `bool` takes `true`/`false`, `1`/`0` and the strings
  `"1"`, `"0"`, `"true"`, `"false"`. `null` for a non-nullable parameter and
  every other value fail mapping.
- **Dates:** `DateTimeImmutable` parameters take ISO-8601 strings
  (`2026-01-02`, `2026-01-02T10:00:00Z`, `2026-01-02T10:00:00.5+01:00`) or
  integer Unix timestamps (JSON numbers such as `1700000000`; a digit string
  is not a timestamp). Relative formats such as `"tomorrow"` and `""` are
  rejected. Built-in PHP classes other than these (mutable `DateTime`,
  `ArrayObject`, ...) and classes extending them are never built from client
  data.
- **Numbers out of range:** a body number that does not fit a float (`1e400`)
  fails mapping ("Request body contains a number that is out of range")
  wherever it appears, including `mixed` and `int|float` parameters.
- **Framework attribute names:** a request attribute that is not mapped
  (`route`, `handler`, `middleware`, `request-target`, ...) also keeps a
  client value of the same name out of the DTO.
- **Collections:** an `array` parameter is typed by its `@param` (or
  `@phpstan-param`, `@psalm-param`, promoted-property `@var`) tag:
  `array<T>`, `array<K, T>`, `list<T>`, `non-empty-array<T>`,
  `non-empty-list<T>` and `T[]`, nested to any depth. `T` may be a scalar,
  an enum, `DateTimeImmutable`, `UuidInterface` or a DTO class; short class
  names resolve against the DTO's namespace and `use` imports. Every item is
  cast and checked; a wrong item fails mapping and names its path
  (`$items[2].size`). Item types the caster cannot check (unions other than
  `T|null`, unknown classes, pseudo-types such as `positive-int`) fail mapping
  instead of passing values through unchecked, and so does a tag that names
  the parameter but cannot be read, or several unnamed `@var` tags in one
  constructor docblock.

## Error Handling

`MappingException::getClientMessage()` returns text that is safe to send to a
client: the name of a missing or invalid parameter, "Request body is not valid
JSON", or a generic message. Class names and PHP error text stay in
`getMessage()` and the previous exceptions; the Mezzio `dto.error_handler`
logs them with `error_log()` and answers HTTP 400. A `TypeError` raised while
validating the mapped DTO (for example a custom string constraint given an
array) is a `MappingException` with the generic message when PHP names the type
the client sent to a top-level untyped or `mixed` parameter; every other
`TypeError` (including values inside nested DTOs, collection items and array
elements) and every other validator exception propagates unchanged.

The default `dto.error_handler` answers every mapping and validation failure with HTTP 400,
`Content-Type: application/json` and a problem-details style body:

```json
{
    "type": "about:blank",
    "title": "Validation Failed",
    "status": 400,
    "detail": "DTO validation failed",
    "errors": {
        "name": ["Name is required", "Name must be at least 3 characters"],
        "description": ["Description is required"]
    }
}
```

- `title` is `Validation Failed` for a `ValidationException` and `Bad Request` for a
  `MappingException`.
- `detail` is the message of the `ValidationException`, or `getClientMessage()` of a
  `MappingException`.
- `errors` is only present for validation failures: a map from property path to the list of
  all its violation messages (`ValidationException::getErrors()` returns a plain string for a
  property when a custom validator supplies one).

## Benefits

### For Handlers
✅ Return DTOs directly (not `ResponseInterface`)
✅ No `ApiResponse` wrapper calls
✅ No manual `->toArray()` calls
✅ Perfect type safety
✅ Ultra clean (often one line!)

### For Response DTOs
✅ Control their own HTTP status code
✅ Self-serializing (`jsonSerialize()`)
✅ Single Responsibility Principle

### For Testing
✅ Test handler returns actual DTO
✅ No mocking `ApiResponse`
✅ Test serialization separately
✅ More maintainable

### For Architecture
✅ Perfect symmetry: Request DTOs IN, Response DTOs OUT
✅ Consistent pattern across all handlers
✅ Type-safe end-to-end

## Requirements

- PHP 8.4 (>= 8.4.28), PHP 8.5 (>= 8.5.13) or PHP 8.6
- PSR-7 (HTTP Message Interface)
- PSR-15 (HTTP Server Middleware)
- `ext-tokenizer` (reads the `use` imports for collection item types)
- Optional: `symfony/validator` for validation with `SymfonyValidatorAdapter` (without it the Mezzio
  provider uses `NullValidator`), `laminas/laminas-servicemanager` for the Mezzio integration
- Mezzio or any PSR-15 compatible framework

## Related Packages

This package is part of the MethorZ HTTP middleware ecosystem:

| Package | Description |
|---------|-------------|
| **[methorz/http-dto](https://github.com/methorz/http-dto)** | Automatic HTTP ↔ DTO conversion (this package) |
| **[methorz/http-problem-details](https://github.com/methorz/http-problem-details)** | RFC 7807 error handling middleware |
| **[methorz/http-cache-middleware](https://github.com/methorz/http-cache-middleware)** | HTTP caching with ETag support |
| **[methorz/http-request-logger](https://github.com/methorz/http-request-logger)** | Structured logging with request tracking |
| **[methorz/openapi-generator](https://github.com/methorz/openapi-generator)** | Automatic OpenAPI spec generation from DTOs |

These packages work together seamlessly in PSR-15 applications.

## License

MIT License. See [LICENSE](LICENSE) file for details.

## Author

**Thorsten Merz**

---

**Made with ❤️ for clean, type-safe APIs**
