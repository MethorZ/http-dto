<?php

declare(strict_types=1);

namespace MethorZ\Dto;

use JsonException;
use MethorZ\Dto\Cache\ReflectionCache;
use MethorZ\Dto\Caster\CasterRegistry;
use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Caster\CollectionCaster;
use MethorZ\Dto\Caster\DateTimeCaster;
use MethorZ\Dto\Caster\DtoCaster;
use MethorZ\Dto\Caster\EnumCaster;
use MethorZ\Dto\Caster\ScalarCaster;
use MethorZ\Dto\Caster\UuidCaster;
use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Exception\ValidationException;
use MethorZ\Dto\Validator\NullValidator;
use MethorZ\Dto\Validator\ValidatorInterface;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionNamedType;
use ReflectionParameter;
use Throwable;
use TypeError;

use function array_key_exists;
use function array_merge;
use function array_values;
use function explode;
use function get_debug_type;
use function in_array;
use function is_array;
use function is_bool;
use function is_finite;
use function is_float;
use function json_decode;
use function preg_match;
use function strtolower;
use function trim;

use const JSON_THROW_ON_ERROR;

final readonly class RequestDtoMapper implements RequestDtoMapperInterface
{
    private CasterRegistry $casterRegistry;
    private ReflectionCache $reflectionCache;
    private ValidatorInterface $validator;

    public function __construct(
        ?ValidatorInterface $validator = null,
        ?CasterRegistry $casterRegistry = null,
        ?ReflectionCache $reflectionCache = null,
    ) {
        $this->validator = $validator ?? new NullValidator();
        $this->casterRegistry = $casterRegistry ?? $this->createDefaultCasterRegistry();
        $this->reflectionCache = $reflectionCache ?? new ReflectionCache();
    }

    /**
     * Create default caster registry with all built-in casters
     */
    private function createDefaultCasterRegistry(): CasterRegistry
    {
        $registry = new CasterRegistry();

        // Register built-in casters in priority order
        $registry->register(new ScalarCaster());
        $registry->register(new DateTimeCaster());
        $registry->register(new UuidCaster());
        $registry->register(new EnumCaster());

        // DtoCaster needs registry to handle nested structures via CollectionCaster
        $dtoCaster = new DtoCaster($registry);
        $registry->register($dtoCaster);

        // CollectionCaster needs both registry AND dtoCaster for proper nested DTO handling
        $collectionCaster = new CollectionCaster($registry, $dtoCaster);
        $registry->register($collectionCaster);

        return $registry;
    }

    /**
     * @template T of object
     * @param class-string<T> $dtoClass
     * @return T
     * @throws MappingException
     * @throws ValidationException
     */
    public function map(string $dtoClass, ServerRequestInterface $request): object
    {
        try {
            // Use cached reflection for performance (~87% faster for cached DTOs)
            $reflection = $this->reflectionCache->getReflection($dtoClass);
            $constructor = $reflection->getConstructor();
            if ($constructor === null) {
                throw MappingException::noConstructor($dtoClass);
            }

            // Get data from request (parsed body + route attributes)
            $requestData = $this->extractRequestData($request);

            // Get cached constructor parameters for performance
            $parameters = $this->reflectionCache->getConstructorParameters($dtoClass);

            // Map constructor parameters
            $constructorArgs = $this->mapConstructorParameters(
                $parameters,
                $requestData,
                $dtoClass,
            );

            $looseInputTypes = $this->looseInputTypes($parameters, $constructorArgs, $requestData);

            // Instantiate from this strict_types file: unlike
            // ReflectionClass::newInstanceArgs() no weak coercion (true -> 1)
            $dto = new $dtoClass(...$constructorArgs);
        } catch (MappingException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw MappingException::instantiationFailed($dtoClass, $e);
        }

        // Validate DTO (validator throws ValidationException if validation fails).
        // Built-in constraints turn values of the wrong type into violations; a
        // constraint validator written for one type can still raise a TypeError.
        // It is a mapping failure only when PHP reports a value of the type that
        // the client sent to an untyped or mixed parameter; any other exception
        // is a developer error and propagates unchanged.
        try {
            $this->validator->validate($dto);
        } catch (TypeError $e) { // @phpstan-ignore catch.neverThrown (raised at runtime by constraint validators)
            if (! self::isCausedByLooseInput($e, $looseInputTypes)) {
                throw $e;
            }

            throw MappingException::unvalidatableValue($dtoClass, $e);
        }

        return $dto;
    }

    /**
     * Extract data from request body, query parameters, and route attributes
     *
     * Priority order (highest to lowest):
     * 1. Route and middleware attributes (e.g., {id} from /items/{id}, an
     *    authenticated user id): always win, whatever their value, including
     *    null, objects and arrays, so client input never replaces them
     * 2. Request body (POST/PUT JSON or form data)
     * 3. Query parameters (e.g., ?limit=10&offset=0)
     *
     * @return array<string, mixed>
     * @throws MappingException When a JSON body is not valid JSON or a body number is not finite
     */
    private function extractRequestData(ServerRequestInterface $request): array
    {
        // Start with query parameters (lowest priority)
        $data = $request->getQueryParams();

        // Get parsed body (POST/PUT data) - higher priority than query params
        $body = $request->getParsedBody();

        if (is_array($body) && $body !== []) {
            // Body already parsed and contains data (form data or upstream middleware)
            $this->assertFiniteNumbers($body);
            $data = array_merge($data, $body);
        } elseif (self::isJsonContentType($request->getHeaderLine('Content-Type'))) {
            // PSR-7 doesn't auto-parse JSON - do it manually if Content-Type is JSON
            $decoded = $this->decodeJsonBody($request);
            $this->assertFiniteNumbers($decoded);
            $data = array_merge($data, $decoded);
        }

        // Exclude known PSR-7 and framework internal attributes
        $excludedAttributes = [
            'request-target',
            'middleware-matched',
            'handler',
            'middleware',
            '_route',
            '_route_params',
            '__route__',
            'route',
        ];

        // Merge route and middleware attributes last: they always win. An
        // excluded attribute is not mapped, and its key is not taken from the
        // client either, so a client cannot fill a parameter that shares a
        // name with a framework attribute the request carries.
        foreach ($request->getAttributes() as $key => $value) {
            if (in_array($key, $excludedAttributes, true)) {
                unset($data[$key]);
                continue;
            }
            $data[$key] = $value;
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * Whether a Content-Type header names a JSON body: "application/json" or an
     * "application/*+json" type (e.g. application/problem+json), whatever the
     * case, with or without parameters such as "; charset=utf-8"
     */
    private static function isJsonContentType(string $contentType): bool
    {
        $mediaType = strtolower(trim(explode(';', $contentType, 2)[0]));

        return preg_match('#^application/(?:[a-z0-9.!\#$&^_-]+\+)?json$#', $mediaType) === 1;
    }

    /**
     * Types (as PHP's TypeError messages name them: get_debug_type(), but
     * "true"/"false" for bools) of the request values that reach
     * parameters without a type or typed mixed: only these can be of a type the
     * DTO did not declare
     *
     * @param array<ReflectionParameter> $parameters
     * @param array<int, mixed> $args
     * @param array<string, mixed> $requestData
     * @return list<string>
     */
    private function looseInputTypes(array $parameters, array $args, array $requestData): array
    {
        $types = [];

        foreach (array_values($parameters) as $index => $parameter) {
            $type = $parameter->getType();
            $isLoose = $type === null || ($type instanceof ReflectionNamedType && $type->getName() === 'mixed');

            if ($isLoose && array_key_exists($parameter->getName(), $requestData) && array_key_exists($index, $args)) {
                // PHP names a bool in a TypeError by its value ("true given")
                $value = $args[$index];
                $types[] = is_bool($value) ? ($value ? 'true' : 'false') : get_debug_type($value);
            }
        }

        return $types;
    }

    /**
     * Whether PHP rejected a value of a type that the client sent to a loose parameter
     *
     * Matches PHP's argument check message ("... must be of type string, array
     * given"); the type named as given must be one of $looseInputTypes.
     *
     * @param list<string> $looseInputTypes
     */
    private static function isCausedByLooseInput(TypeError $error, array $looseInputTypes): bool
    {
        if (preg_match('/must be of type [^,]+, (\S+) given(?:,|$)/', $error->getMessage(), $matches) !== 1) {
            return false;
        }

        return in_array($matches[1], $looseInputTypes, true);
    }

    /**
     * Reject INF and NAN anywhere in body data: JSON numbers such as 1e400
     * decode to INF and would otherwise reach mixed, float and int|float
     * parameters
     *
     * @param array<mixed> $data
     * @throws MappingException
     */
    private function assertFiniteNumbers(array $data): void
    {
        foreach ($data as $value) {
            if (is_float($value) && ! is_finite($value)) {
                throw MappingException::nonFiniteNumber();
            }

            if (is_array($value)) {
                $this->assertFiniteNumbers($value);
            }
        }
    }

    /**
     * Decode a JSON request body; an empty body counts as no data
     *
     * @return array<mixed>
     * @throws MappingException When the body is not valid JSON
     */
    private function decodeJsonBody(ServerRequestInterface $request): array
    {
        // PSR-7 requires __toString() to seek to the start before reading
        $rawBody = (string) $request->getBody();

        if (trim($rawBody) === '') {
            return [];
        }

        try {
            $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw MappingException::malformedJson($e);
        }

        // A top-level scalar or null carries no named values
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Map constructor parameters from request data
     *
     * @param array<ReflectionParameter> $parameters
     * @param array<string, mixed> $requestData
     * @return array<int, mixed>
     * @throws MappingException
     * @throws CastException
     * @throws \ReflectionException
     */
    private function mapConstructorParameters(
        array $parameters,
        array $requestData,
        string $dtoClass,
    ): array {
        $args = [];

        foreach ($parameters as $parameter) {
            $paramName = $parameter->getName();

            // Check if value exists in request data
            if (array_key_exists($paramName, $requestData)) {
                $args[] = $this->castParameterValue(
                    $requestData[$paramName],
                    $parameter,
                );
                continue;
            }

            // Use default value if available
            if ($parameter->isDefaultValueAvailable()) {
                $args[] = $parameter->getDefaultValue();
                continue;
            }

            // If parameter is nullable, pass null instead of throwing
            if ($parameter->allowsNull()) {
                $args[] = null;
                continue;
            }

            // Parameter is required but missing
            throw MappingException::missingRequiredParameter(
                $dtoClass,
                $paramName,
            );
        }

        return $args;
    }

    /**
     * Cast request value to match parameter type using caster registry
     *
     * A cast failure is rethrown naming the parameter ("$name", or a path such
     * as "$items[2].size" for nested DTOs and collections), with the caster's
     * exception as previous.
     *
     * @throws CastException
     */
    private function castParameterValue(mixed $value, ReflectionParameter $parameter): mixed
    {
        // Resolve appropriate caster
        $caster = $this->casterRegistry->resolve($parameter);

        // No caster found - return value as-is
        if ($caster === null) {
            return $value;
        }

        // Cast using resolved caster
        try {
            return $caster->cast($value, $parameter);
        } catch (CastException $e) {
            throw CastException::forParameter($parameter->getName(), $e);
        }
    }
}
