# Upgrade Guide

## Upgrading from v3.x to v4.0

Version 4.0 requires PHP `~8.4.28 || ~8.5.13 || ~8.6.0` (8.4.28 and 8.5.13 are security releases; PHP 8.6 is now supported).

Version 4.0 fixes security issues in request mapping. Code that calls the package does not change, but requests that 3.x accepted can now fail mapping with a `MappingException` (HTTP 400 with the Mezzio default error handler). The full list is in the CHANGELOG under "Security".

| Input | 3.x | 4.0 |
|---|---|---|
| Client sends `userId` while the route/auth attribute `userId` is `null`, an object or an array | client value used | attribute used |
| `"false"`, `"no"`, `2`, `[]` for `bool` | `true` / `true` / `true` / `false` | `MappingException` |
| `"1"`, `"0"`, `"true"`, `"false"`, `1`, `0` for `bool` | `true` / `false` | unchanged |
| `"1e999"` for `float` | `INF` | `MappingException` |
| `true`, `1.5` for `string` | `"1"` / `"1.5"` | `MappingException` |
| `null` for non-nullable `string`, `float`, `bool` | `""` / `0.0` / `false` | `MappingException` |
| `""`, `"tomorrow"`, `"2026-02-30"` for `DateTimeImmutable` | now / tomorrow / 2026-03-02 | `MappingException` |
| Nested DTO key sent as `null` (parameter has a default) | default | `null` if nullable, else `MappingException` |
| Nested DTO key absent, nullable parameter without default | `MappingException` | `null` |
| Malformed JSON body with `Content-Type: application/json` | treated as no data | `MappingException` |
| `1e400` anywhere in the body (JSON or parsed body) | `INF` | `MappingException` |
| `{"datetime": "+1 day"}` for a `?DateTime` (mutable) parameter or a class extending a built-in class | object built | `MappingException` |
| Client `route` / `handler` while the request carries that attribute | client value used | parameter default |
| `@param list<Item> \| null $items`, unreadable `@param` naming `$items`, several unnamed constructor `@var` tags | items unchecked | checked, or `MappingException` |
| `TypeError` from a constraint validator given the client's value of a top-level untyped or `mixed` parameter | HTTP 500 | `MappingException` (HTTP 400); other `TypeError`s (nested DTOs, collection items, array elements) still propagate |
| Raw arrays or wrong scalars in `array<ItemDto>`, `list<int>`, `array<string>` | passed through | cast or `MappingException` |

**What to do:**

- Send JSON booleans, numbers and ISO-8601 dates (or integer Unix timestamps as JSON numbers); query strings keep working with `"1"`, `"0"`, `"true"`, `"false"` and numeric strings.
- Declare optional fields as nullable (`?string`, `?bool`) or give them a default and leave the key out.
- Use `DateTimeImmutable` (or `DateTimeInterface`) instead of mutable `DateTime` or your own date subclass for date parameters.
- Do not name DTO parameters after framework attributes (`route`, `handler`, `middleware`) when your requests carry them.
- Type every `array` DTO parameter with a supported `@param` tag (`array<T>`, `list<T>`, `T[]`, ...). Item types the caster cannot check fail mapping.
- Custom error handlers: send `MappingException::getClientMessage()` to the client, not `getMessage()`, and log the exception for the details.
- Code that read the DTO class or the `TypeError` text from `getMessage()` of `instantiationFailed()` or `missingRequiredParameter()`: use `getDtoClass()` and `getPrevious()`.

## Upgrading from v2.x to v3.0

Version 3.0 introduces a **breaking change** in request mapping: `int` parameters accept only values that are exact integers. Code that calls the package does not change; requests that v2 accepted can now fail.

### `int` parameters reject values that are not exact integers

In v2 every value for an `int` DTO parameter was converted: numeric values with `(int)`, which cut off fractions, exponents and overflow silently before validation ran; `null` became `0`; `true` and `false` became `1` and `0` (the DTO is built through `ReflectionClass::newInstanceArgs()`, which coerces in weak mode). From v3.0 such values fail mapping with a `MappingException` (its previous exception is a `CastException`); the Mezzio default error handler answers HTTP 400.

| Input for an `int` parameter | v2.x | v3.0 |
|---|---|---|
| `"42"`, `"+42"`, `"007"`, `" 42 "` | `42` / `42` / `7` / `42` | unchanged |
| `42`, `2.0` (JSON float) | `42` / `2` | unchanged |
| `null` for `?int` or `int\|null` | `null` | unchanged |
| key absent, parameter has a default | default | unchanged |
| `null` for a non-nullable `int` (with or without default) | `0` | `MappingException` |
| `true`, `false` (nullable or not) | `1`, `0` | `MappingException` |
| `"1.5"`, `2.5` | `1` / `2` | `MappingException` |
| `"2.0"` (decimal notation in a string) | `2` | `MappingException` |
| `"1e3"` | `1000` | `MappingException` |
| `"9223372036854775808"` (beyond `PHP_INT_MAX`) | `PHP_INT_MAX` | `MappingException` |
| `INF`, `NAN`, floats beyond the int range | platform-dependent int | `MappingException` |
| `"abc"`, `""`, arrays, objects | `MappingException` (constructor `TypeError`) | `MappingException` (`CastException`) |

The same rule applies to nested DTOs and to items of `array<int>` collections. Collection items differ from the table in one row: `"abc"`, arrays and objects in an `array<int>` were kept unconverted in v2 and are rejected in v3.0.

Nested DTOs and collection items keep their v2 handling of `null`: a key whose value is `null` counts as absent, so the parameter default applies, and a parameter without a default fails with "Missing required parameter".

`float`, `string` and `bool` parameters are not affected; they keep their v2 casts, including `null` -> `0.0` / `""` / `false` for non-nullable parameters.

**What to do:**

- Clients that send integers for `int` fields need no change.
- A field that may be empty: declare it `?int` (or `int|null`) and send `null`, or leave the key out and give the parameter a default. Do not send `null` for a non-nullable `int` that has a default; leave the key out instead.
- A field fed by a checkbox or toggle: declare it `bool`, or convert to `0`/`1` in the client.
- A field that must accept fractional input: declare it `float` (or `string`) and round explicitly in your own code.

## Upgrading from v1.x to v2.0

Version 2.0 introduces a **breaking change** that simplifies handler signatures and enables true type safety.

### What Changed

**`DtoHandlerInterface` is now a marker interface.**

In v1.x, the interface defined:
```php
interface DtoHandlerInterface
{
    public function __invoke(ServerRequestInterface $request, $dto): JsonSerializableDto;
}
```

In v2.0, it's now an empty marker interface:
```php
interface DtoHandlerInterface
{
    // Marker interface - implementations define their own __invoke() signature
}
```

### Why This Change?

PHP's contravariance rules prevented implementations from adding type hints to the `$dto` parameter. By making the interface a marker, implementations can now use **fully-typed DTO parameters**:

```php
// v1.x - Untyped parameter, required PHPDoc for type discovery
/**
 * @param CreateItemRequest $dto
 */
public function __invoke(ServerRequestInterface $request, $dto): JsonSerializableDto
{
    /** @var CreateItemRequest $dto */
    // ...
}

// v2.0 - Fully typed parameter!
public function __invoke(ServerRequestInterface $request, CreateItemRequest $dto): JsonSerializableDto
{
    // No PHPDoc or @var needed!
}
```

### Migration Steps

1. **Add type hints** to your `$dto` parameters:

   Before:
   ```php
   /**
    * @param CreateItemRequest $dto
    */
   public function __invoke(
       ServerRequestInterface $request,
       $dto
   ): JsonSerializableDto {
       /** @var CreateItemRequest $dto */
       return $this->service->create($dto);
   }
   ```

   After:
   ```php
   public function __invoke(
       ServerRequestInterface $request,
       CreateItemRequest $dto  // Now typed!
   ): JsonSerializableDto {
       return $this->service->create($dto);
   }
   ```

2. **Remove** `assert($dto instanceof YourDto)` statements (no longer needed)

3. **Remove** `/** @var YourDto $dto */` annotations (no longer needed)

4. **Optionally remove** `@param` PHPDoc if only used for type hinting

### Benefits

- **True type safety**: PHP enforces the DTO type at runtime
- **Perfect IDE support**: Full autocomplete without PHPDoc workarounds
- **Static analysis**: PHPStan/Psalm catch type errors at build time
- **Simpler code**: No PHPDoc annotations or assertions needed
- **Better refactoring**: Rename/move DTOs with full IDE support

### Error Messages

If you forget to add a type hint, you'll see this helpful error:

```
The $dto parameter in YourHandler::__invoke() must have a class type hint. Found: no type
```

Simply add the type hint to fix it.

### Compatibility

- **PHP 8.1+**: Required (same as v1.x)
- **Mezzio 3.x**: Fully compatible
- **Symfony Validator**: Optional, works as before

### Questions?

If you encounter issues during migration, please [open an issue](https://github.com/methorz/http-dto/issues).

