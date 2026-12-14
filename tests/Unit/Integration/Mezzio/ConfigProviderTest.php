<?php

declare(strict_types=1);

namespace MethorZ\Dto\Tests\Unit\Integration\Mezzio;

use MethorZ\Dto\Caster\CastException;
use MethorZ\Dto\Exception\MappingException;
use MethorZ\Dto\Exception\ValidationException;
use MethorZ\Dto\Integration\Mezzio\ConfigProvider;
use MethorZ\Dto\Response\JsonResponseFactory;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * The default error handler shows the client generic or parameter-only text and logs the cause
 */
final class ConfigProviderTest extends TestCase
{
    private string $logFile;
    private string|false $previousErrorLog;

    protected function setUp(): void
    {
        $logFile = tempnam(sys_get_temp_dir(), 'dto-log');
        $this->assertIsString($logFile);
        $this->logFile = $logFile;
        $this->previousErrorLog = ini_set('error_log', $this->logFile);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->previousErrorLog === false ? '' : $this->previousErrorLog);
        unlink($this->logFile);
    }

    /**
     * @throws \JsonException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testTypeErrorDetailIsGenericAndTheCauseIsLogged(): void
    {
        $previous = new \TypeError('App\\Dto\\SecretDto::__construct(): Argument #1 ($id) must be of type int');
        $exception = MappingException::instantiationFailed('App\\Dto\\SecretDto', $previous);

        $body = $this->decode($this->handle($exception));

        $this->assertSame('Bad Request', $body['title']);
        $this->assertSame('The request could not be mapped to the expected input', $body['detail']);
        $this->assertStringNotContainsString('SecretDto', (string) json_encode($body));

        $log = (string) file_get_contents($this->logFile);
        $this->assertStringContainsString('App\\Dto\\SecretDto', $log);
        $this->assertStringContainsString('must be of type int', $log);
    }

    /**
     * @throws \JsonException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testHandlerSignatureFailureDetailIsGeneric(): void
    {
        $exception = new MappingException('Failed to analyze handler signature: Class "App\\Secret" does not exist');

        $body = $this->decode($this->handle($exception));

        $this->assertSame('The request could not be mapped to the expected input', $body['detail']);
    }

    /**
     * @throws \JsonException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testCastFailureDetailNamesOnlyTheParameter(): void
    {
        $cast = CastException::forParameter(
            'amount',
            CastException::invalidValue('int', 'x', 'Value is not an integer'),
        );
        $exception = MappingException::instantiationFailed('App\\Dto\\SecretDto', $cast);

        $body = $this->decode($this->handle($exception));

        $this->assertSame('Invalid value for parameter "$amount"', $body['detail']);
    }

    /**
     * @throws \JsonException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testNonUtf8InTheParameterPathStillProducesJson(): void
    {
        $cast = CastException::forParameter(
            "na\xB1me",
            CastException::invalidValue('int', 'x', 'Value is not an integer'),
        );
        $exception = MappingException::instantiationFailed('App\\Dto\\SecretDto', $cast);

        $response = $this->handle($exception);

        $this->assertSame(400, $response->getStatusCode());
        $detail = $this->decode($response)['detail'];
        $this->assertIsString($detail);
        $this->assertStringContainsString('Invalid value for parameter', $detail);
    }

    /**
     * @throws \JsonException
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    public function testNonUtf8InValidationErrorsStillProducesJson(): void
    {
        $exception = new ValidationException('Validation failed', ["fi\xB1eld" => "bad \xB1 value"]);

        $response = $this->handle($exception);
        $body = $this->decode($response);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('Validation Failed', $body['title']);
        $this->assertIsArray($body['errors']);
        $this->assertCount(1, $body['errors']);
    }

    /**
     * @throws \PHPUnit\Event\NoPreviousThrowableException
     */
    private function handle(ValidationException|MappingException $exception): ResponseInterface
    {
        $psr17 = new Psr17Factory();
        $jsonResponseFactory = new JsonResponseFactory($psr17, $psr17);
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturnMap([[JsonResponseFactory::class, $jsonResponseFactory]]);

        $factories = (new ConfigProvider())->getDependencies()['factories'];
        $this->assertIsArray($factories);
        $factory = $factories['dto.error_handler'];
        $this->assertIsCallable($factory);
        $handler = $factory($container);
        $this->assertIsCallable($handler);
        $response = $handler($exception);
        $this->assertInstanceOf(ResponseInterface::class, $response);

        return $response;
    }

    /**
     * @return array<string, mixed>
     * @throws \JsonException
     */
    private function decode(ResponseInterface $response): array
    {
        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($body);

        /** @var array<string, mixed> $body */
        return $body;
    }
}
