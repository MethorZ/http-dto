# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [3.0.1] - Unreleased

### Fixed
- A cast failure names the parameter again. Since 3.0.0 the `int` cast fails in the caster before the constructor runs, so the `MappingException` message had lost the parameter name that the constructor `TypeError` used to carry. A `CastException` from any caster is now rethrown naming the parameter, with the caster's exception as previous: `Failed to instantiate DTO "App\Dto\X": Cannot cast parameter "$taxWithheldFromYear": Cannot cast value of type "string" to "int": Value is not an integer`. Nested DTOs and collection items give the full path, e.g. `"$address.zip"` or `"$items[2].size"`. The exception types are unchanged: `RequestDtoMapper` still throws a `MappingException` (HTTP 400 with the Mezzio default error handler) whose previous exception is a `CastException`. The new `CastException::forParameter()` factory that does this is marked `@internal`.

## [3.0.0] - Unreleased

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

[2.2.1]: https://github.com/methorz/http-dto/releases/tag/v2.2.1
[2.2.0]: https://github.com/methorz/http-dto/releases/tag/v2.2.0
[2.1.3]: https://github.com/methorz/http-dto/releases/tag/v2.1.3
[2.1.2]: https://github.com/methorz/http-dto/releases/tag/v2.1.2
[2.1.1]: https://github.com/methorz/http-dto/releases/tag/v2.1.1
[2.1.0]: https://github.com/methorz/http-dto/releases/tag/v2.1.0
[2.0.0]: https://github.com/methorz/http-dto/releases/tag/v2.0.0
[1.1.0]: https://github.com/methorz/http-dto/releases/tag/v1.1.0
[1.0.0]: https://github.com/methorz/http-dto/releases/tag/v1.0.0

