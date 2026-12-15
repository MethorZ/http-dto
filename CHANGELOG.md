# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [4.1.1] - 2026-12-15

### Changed

- Copyright holder in LICENSE is now MethorZ.

## [4.1.0] - 2026-12-15

### Fixed
- `AutoDtoInjectionMiddleware`, `DtoParameterInjectionMiddleware` and `DtoHandlerWrapper` no longer throw a `TypeError` when a handler returns a `ResponseInterface`: it is passed through unchanged, a `JsonSerializableDto` is serialized, and any other return value raises an `UnexpectedValueException`. The three copies of `extractDtoClass()` are now `DtoHandlerInvoker::resolveDtoClass()`, and the handler call is `DtoHandlerInvoker::invoke()` (new internal helper).
- `JsonResponseFactory::create()` always encodes with `JSON_THROW_ON_ERROR`, also with custom `$encodingOptions`. Before, an encoding error made `json_encode()` return `false`. Public behavior change: custom options that did not include the flag now throw a `JsonException` instead of failing later with a `TypeError`.
- A 204 response from `JsonResponseFactory::fromDto()` has an empty body and no `Content-Type` header (RFC 9110). `EmptyResponse` is documented accordingly.
- `SymfonyValidatorAdapter` keeps all violation messages of a property, as the README documents. Before, the last message replaced the earlier ones. Public behavior change: `ValidationException::getErrors()` now returns `array<string, string|list<string>>`; the adapter returns a list per property, custom validators may still pass a string.
- `RequestDtoMapper` recognizes a JSON request by `Content-Type` case-insensitively, with parameters (`application/json; charset=utf-8`) and with the `+json` suffix (`application/problem+json`). It no longer treats a header that merely contains the text `application/json` (for example `text/plain; format=application/json`) or `application/jsonp` as JSON.
- A client-controlled collection key is bounded (40 characters) and reduced to `[A-Za-z0-9_.-]` in the client-safe `MappingException` message; the whole parameter path is cut at 100 characters. Before, the key was reflected unbounded.
- `DtoHandlerAbstractFactory` autowires constructor parameters by name: a built-in or defaulted parameter between services no longer shifts the services onto the wrong parameters, and a defaulted service that the container does not have keeps its default.
- `DtoTransformer::toSnakeCase()` and `toCamelCase()` no longer throw a `TypeError` for lists (integer keys) inside the array.
- `RequestDtoMapperMiddleware` no longer catches and rethrows the mapping exceptions.
- `DtoArrayConversionTrait::fromArray()` documents `InvalidArgumentException` and `ReflectionException` and builds the DTO without `new static`.

### Changed
- `ext-tokenizer` is a required extension (the collection item type reader uses `PhpToken`).
- PHPStan runs with `phpstan-strict-rules`. The baseline is gone: its entries for production code were fixed in the code, and the test code has two documented ignores in `phpstan.neon` (undocumented checked exceptions in test methods, and `$this->assertX()` calls).
- README: the wrapper factory example takes the three real arguments (mapper, `JsonResponseFactory`, error handler), the `::wrap:` route syntax is gone (handlers are wrapped by `DtoHandlerAbstractFactory`), the default error response is documented (HTTP 400, `application/json`, `type`, `title`, `status`, `detail` and an `errors` map of property to messages), the namespace is `MethorZ\`, and Symfony Validator is listed as optional.
- ADR 001 is marked Accepted and matches the implementation.

### Added
- Tests for `AutoDtoInjectionMiddleware`, `DtoParameterInjectionMiddleware`, `RequestDtoMapperMiddleware`, `DtoValidationErrorMiddleware`, `AutoJsonResponseMiddleware`, `DtoHandlerAbstractFactory`, `DtoHandlerWrapperFactory`, `DtoHandlerInvoker`, `EmptyResponse`, `JsonResponseFactory`, `CastWith`, `MapRequestTo` and `UuidCaster`.

## [4.0.0] - 2026-12-14

Major release: it closes security issues in request mapping, and requests that 3.x accepted can now fail mapping. See [UPGRADE.md](UPGRADE.md).

### Security
- Route and middleware attributes always win over client input. Before, an attribute whose value was `null`, an object or an array was skipped, so a client could set the parameter (for example `userId`) through the query string or body.
- Collection items are checked against the `@param` type. Before, `array<ShortName>` passed raw arrays (short names were not resolved against the namespace and `use` imports), `list<T>` was ignored, `array<string>` accepted arrays and objects, and enum items called a method that did not exist. Supported: `array<T>`, `array<K, T>`, `list<T>`, `non-empty-array<T>`, `non-empty-list<T>`, `T[]`, nested. Unsupported item types (unions other than `T|null`, unknown classes, pseudo-types such as `positive-int`) now fail mapping instead of passing values through.
- Strict scalar casts for top-level parameters, nested DTOs and collection items (`ScalarCaster`, `DtoCaster`, `CollectionCaster`):
  - `bool`: only `true`/`false`, `1`/`0` and the strings `"1"`, `"0"`, `"true"`, `"false"` (case-insensitive). `"false"`, `"no"`, other strings, other numbers and arrays no longer become `true`/`false`.
  - `float`: only finite ints, floats and numeric strings. `"1e999"` (INF), `NAN` and non-numeric strings are rejected.
  - `string`: only strings and ints. Floats, bools, arrays and objects are rejected.
  - `null` for a non-nullable `string`, `float` or `bool` is rejected instead of becoming `""`, `0.0` or `false`.
  - Nested DTOs and DTO collection items treat `null` like top-level parameters: a key sent with `null` gives `null` for a nullable parameter and fails for a non-nullable one (before, it counted as absent and got the default). An absent nullable parameter without a default gets `null` instead of failing with "Missing required parameter".
  - DTOs are built with `new` from strict-types code, so the constructor no longer coerces values in weak mode (`true` for an `int|string` union stays rejected).
- `MappingException` messages for clients no longer contain class names or PHP `TypeError` text. New `MappingException::getClientMessage()` (generic text, or the name of the missing or invalid parameter), `getParameterPath()` and `getDtoClass()`. `getMessage()` of `instantiationFailed()` and `missingRequiredParameter()` no longer names the DTO class; the cause stays available as the previous exception.
- The Mezzio `dto.error_handler` sends `getClientMessage()` as `detail`, logs the DTO class and cause chain with `error_log()`, and encodes with `JSON_INVALID_UTF8_SUBSTITUTE`, so non-UTF-8 input no longer breaks the error response.
- A malformed JSON body (`Content-Type: application/json`) fails with `MappingException::malformedJson()` (HTTP 400) instead of being treated as an empty body. An empty or whitespace-only body still counts as no data.
- `DateTimeImmutable` parameters and items accept only ISO-8601 dates and date-times (`2026-01-02`, `2026-01-02T10:00`, seconds, fractions up to 6 digits, `Z` or an offset). `""`, relative formats (`"tomorrow"`, `"+1 day"`) and invalid dates (`2026-02-30`) are rejected. Ints (JSON numbers) are still read as Unix timestamps; digit strings are not.
- Body numbers that decode to `INF` or `NAN` (`1e400`), in a JSON body or a parsed body, fail mapping with `MappingException::nonFiniteNumber()` (HTTP 400). Before, they reached `mixed`, `int|float` and nested `mixed` parameters.
- Built-in PHP classes (for example mutable `DateTime`, `ArrayObject`) and userland classes extending one are no longer built from client arrays as nested DTOs or collection items. Before, `{"when": {"datetime": "+1 day"}}` built a `DateTime` for a `?DateTime` parameter.
- When the request carries an attribute that is not mapped (`route`, `handler`, `middleware`, `request-target`, `middleware-matched`, `_route`, `_route_params`, `__route__`), a client value with the same key is dropped as well. Before, a DTO parameter named `route` or `handler` took the client value.
- Collection doc types: `list<T> | null` (spaces around `|`) is read, `@var <type> $name` tags in the constructor docblock are used whatever their number, and a tag that names the parameter but cannot be read, or several unnamed `@var` tags, fail mapping. Before, these cases skipped item checks.
- A `TypeError` raised while validating the mapped DTO becomes `MappingException::unvalidatableValue()` (HTTP 400, generic client message, cause as previous exception) when PHP reports a value of the type the client sent to a top-level untyped or `mixed` parameter (for example a string-only custom constraint given an array or `true`). Every other `TypeError`, including one for a value inside a nested DTO, a collection item or an array element, and every other validator exception propagates unchanged.
- `EnumCaster::castToEnum()`, `DateTimeCaster::castToDateTime()`, `UuidCaster::castToUuid()` and `ScalarCaster::castToString()`, `castToFloat()`, `castToBool()`, `castToType()` are new public helpers used by all casters.
- `JsonResponseFactory::DEFAULT_JSON_FLAGS` is now public.

### Changed
- PHP requirement raised to `~8.4.28 || ~8.5.13 || ~8.6.0` (8.4.28 and 8.5.13 are security releases). PHP 8.6 is now supported.
- Updated development dependencies: symfony/validator ^7.4.23 || ^8.1.11, phpunit/phpunit ^13.5, phpstan/phpstan ^2.4, slevomat/coding-standard ^8.32, squizlabs/php_codesniffer ^4.0.4.
- CI tests PHP 8.4.28, 8.5.13 and 8.6.0.

## [3.0.1] - 2026-12-11

### Fixed
- A cast failure names the parameter again. Since 3.0.0 the `int` cast fails in the caster before the constructor runs, so the `MappingException` message had lost the parameter name that the constructor `TypeError` used to carry. A `CastException` from any caster is now rethrown naming the parameter, with the caster's exception as previous: `Failed to instantiate DTO "App\Dto\X": Cannot cast parameter "$taxWithheldFromYear": Cannot cast value of type "string" to "int": Value is not an integer`. Nested DTOs and collection items give the full path, e.g. `"$address.zip"` or `"$items[2].size"`. The exception types are unchanged: `RequestDtoMapper` still throws a `MappingException` (HTTP 400 with the Mezzio default error handler) whose previous exception is a `CastException`. The new `CastException::forParameter()` factory that does this is marked `@internal`.

## [3.0.0] - 2026-12-11

This is a major release because requests that v2 accepted now fail mapping: `int` parameters accept only values that are exact integers. See UPGRADE.md.

### Changed
- **BREAKING**: `int` parameters reject every value that is not an exact integer with a `CastException`, which `RequestDtoMapper` reports as a `MappingException` (HTTP 400 with the Mezzio default error handler). This applies to top-level parameters, nested DTOs and `array<int>` collection items.
- **BREAKING**: `null` for a non-nullable `int` parameter is rejected instead of becoming `0`. This includes an `int` parameter with a default value when the request sends the key with `null`; a key that is absent still gets the default. `null` for `?int` or `int|null` stays `null`, as before.
- **BREAKING**: `true` and `false` for an `int` parameter (nullable or not) are rejected instead of becoming `1` and `0`.
- **BREAKING**: fractional (`"1.5"`, `2.5`), decimal-notation (`"2.0"`), exponent (`"1e3"`) and out-of-range (`"9223372036854775808"`, `INF`, `NAN`) values are rejected instead of being cut off with `(int)` before validation ran.
- Non-numeric strings, arrays and objects for an `int` parameter now fail in the caster. Top-level and nested parameters already failed for them (constructor `TypeError`, also reported as `MappingException`); items of an `array<int>` collection were kept unconverted and are now rejected.

### Added
- `ScalarCaster::castToInt(mixed $value): int`: the shared int conversion rule used by `ScalarCaster`, `DtoCaster` (scalar fallback without a registry) and `CollectionCaster`. It returns an `int` as-is, a finite whole `float` within the int range (`2.0` -> `2`), and a string made of optional surrounding whitespace, an optional `+` or `-` sign and decimal digits within the int range (leading zeros allowed: `"007"` -> `7`). Every other value throws a `CastException`. Callers handle nullable parameters before calling it.

### Unchanged
- `float`, `string` and `bool` parameters keep their v2 casts, including `null` -> `0.0` / `""` / `false` for non-nullable parameters.
- In nested DTOs and collection items a key whose value is `null` is treated like an absent key: the parameter default applies, and a parameter without a default fails with "Missing required parameter".

## [2.2.1] - 2026-10-22

### Fixed
- The Mezzio `ConfigProvider` no longer registers a Symfony Validator factory when `symfony/validator` is not installed. Previously every DTO handler failed with "Class Symfony\Component\Validator\Validation not found" instead of falling back to `NullValidator`.

## [2.2.0] - 2026-10-22

### Changed
- PHP requirement raised to `~8.4.27 || ~8.5.12` (releases patched for php2shell: CVE-2026-109618, CVE-2026-109619). PHP 8.2 and 8.3 are no longer supported.
- Updated dependencies: ramsey/uuid ^4.9; development: symfony/validator ^7.4 || ^8.1, laminas/laminas-servicemanager ^4.5, phpunit/phpunit ^13.4, phpstan/phpstan ^2.3, phpstan/phpstan-strict-rules ^2.1, slevomat/coding-standard ^8.31, squizlabs/php_codesniffer ^4.0.1.

## [2.1.3] - 2026-03-23

### Fixed
- `DtoHandlerWrapper::handle()` now passes raw `ResponseInterface` responses through unchanged instead of attempting JSON serialization via `fromDto()`. Handlers that return binary responses (e.g. file downloads, image serving) no longer cause a `TypeError` → HTTP 500. This mirrors the behaviour of `AutoJsonResponseMiddleware`.

### Changed
- Updated `DtoHandlerInterface` docblock to document `ResponseInterface` as a valid handler return type alongside `JsonSerializableDto`.

### Added
- `DtoHandlerWrapperTest` with coverage for: DTO → JSON serialization, raw `ResponseInterface` passthrough, and `ValidationException` error handler routing.

## [2.1.2] - 2026-01-02

### Fixed
- Nullable constructor parameters without a default value (for example `?string $contractId`) receive `null` when the request does not contain them, instead of failing with "Required parameter ... is missing".

## [2.1.1] - 2026-01-02

### Added
- `EmptyResponse` DTO for DELETE endpoints: HTTP 204 No Content with an empty body.

## [2.1.0] - 2025-12-25

### Added
- Route parameter support: Route parameters (e.g., `{id}` in `/articles/{id}`) are now automatically mapped to DTO properties
- Enhanced attribute filtering: PSR-7 and framework internal attributes are now properly excluded from DTO mapping
- Only scalar route parameters are included in DTO mapping (objects and arrays are excluded)

### Changed
- **Priority order for request data** is now clearly defined:
  - Query parameters (lowest priority)
  - Request body (JSON/form data)
  - Route parameters (highest priority - always wins)
- Expanded list of excluded PSR-7 internal attributes to prevent mapping conflicts

### Technical Details
- Updated `RequestDtoMapper::extractRequestData()` to filter out more internal attributes
- Added: `handler`, `middleware`, `_route`, `_route_params`, `__route__`, `route` to exclusion list
- Non-scalar attribute values are now filtered out automatically

This is a backwards-compatible feature addition. No breaking changes.

## [2.0.0] - 2025-12-22

### Changed
- **BREAKING**: `DtoHandlerInterface` is now a marker interface (empty)
- Implementations must add type hints to their `$dto` parameter
- Removed PHPDoc `@param` fallback for DTO type discovery - type hints are now required
- `DtoHandlerWrapper`, `AutoDtoInjectionMiddleware`, and `DtoParameterInjectionMiddleware` now require typed DTO parameters
- Simplified error messages for missing type hints

### Removed
- PHPDoc parsing logic for DTO type discovery
- `resolveClassFromUseStatements()` method (no longer needed)

### Added
- `UPGRADE.md` with migration guide from v1.x

### Benefits
- True type safety with native PHP type hints
- Perfect IDE autocomplete without PHPDoc workarounds
- Static analysis catches type errors at build time
- Simpler, more maintainable code

## [1.1.0] - 2025-12-21

### Added
- The Mezzio `ConfigProvider` works without configuration: it provides a Symfony Validator factory, falls back to `NullValidator` when Symfony Validator is not installed, and registers a default `dto.error_handler` that returns RFC 7807-style JSON responses.

## [1.0.0] - 2025-11-27

### Added
- Initial release of HTTP DTO library
- Automatic HTTP ↔ DTO conversion via PSR-15 middleware
- JSON, XML, URL-encoded data support
- Symfony Validator integration
- UUID type conversion
- Enum type conversion
- DateTime/DateTimeImmutable conversion
- Custom type converter support
- Flexible validation adapters
- Request body parsing and DTO hydration
- DTO serialization to PSR-7 responses
- Comprehensive test suite
- Complete documentation with examples

[Unreleased]: https://github.com/methorz/http-dto/compare/v4.1.1...HEAD
[4.1.1]: https://github.com/methorz/http-dto/compare/v4.1.0...v4.1.1
[4.1.0]: https://github.com/methorz/http-dto/releases/tag/v4.1.0
[4.0.0]: https://github.com/methorz/http-dto/releases/tag/v4.0.0
[3.0.1]: https://github.com/methorz/http-dto/releases/tag/v3.0.1
[3.0.0]: https://github.com/methorz/http-dto/releases/tag/v3.0.0
[2.2.1]: https://github.com/methorz/http-dto/releases/tag/v2.2.1
[2.2.0]: https://github.com/methorz/http-dto/releases/tag/v2.2.0
[2.1.3]: https://github.com/methorz/http-dto/releases/tag/v2.1.3
[2.1.2]: https://github.com/methorz/http-dto/releases/tag/v2.1.2
[2.1.1]: https://github.com/methorz/http-dto/releases/tag/v2.1.1
[2.1.0]: https://github.com/methorz/http-dto/releases/tag/v2.1.0
[2.0.0]: https://github.com/methorz/http-dto/releases/tag/v2.0.0
[1.1.0]: https://github.com/methorz/http-dto/releases/tag/v1.1.0
[1.0.0]: https://github.com/methorz/http-dto/releases/tag/v1.0.0

