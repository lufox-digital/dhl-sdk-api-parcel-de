<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Test\TestCase\Service;

use Dhl\Sdk\ParcelDe\Shipping\Exception\AuthenticationException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\DetailedServiceException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\ServiceException;
use Dhl\Sdk\ParcelDe\Shipping\Http\HttpServiceFactory;
use Dhl\Sdk\ParcelDe\Shipping\Test\Provider\Http\Credentials\AuthenticationStorageProvider;
use Dhl\Sdk\ParcelDe\Shipping\Test\Provider\Http\RecordedResponseProvider;
use Http\Mock\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;

/**
 * Error responses as sent by the API are turned into exceptions with DHL's reason, HTTP status and retry delay.
 */
class ErrorResponseTest extends TestCase
{
    private function catchException(ResponseInterface $response): ServiceException
    {
        $httpClient = new Client();
        $httpClient->setDefaultResponse($response);

        $service = (new HttpServiceFactory($httpClient))->createShipmentService(
            AuthenticationStorageProvider::authSuccess(),
            new NullLogger(),
            true
        );

        try {
            $service->cancelShipments(['0034043333301010000010001']);
        } catch (ServiceException $exception) {
            return $exception;
        }

        self::fail('The error response did not cause an exception.');
    }

    /**
     * @return array<string, array{string, class-string<ServiceException>, int, string}>
     */
    public static function errorResponses(): array
    {
        return [
            'reason at top level' => [
                'upload-no-type',
                DetailedServiceException::class,
                400,
                'Error 400: Each document entry must include a document type.',
            ],
            'validation messages without status per item' => [
                'upload-long-name',
                DetailedServiceException::class,
                400,
                "Error 400: Bad Request\n"
                . 'Error (documents[0].dataFileName): File name must be at maximum 60 characters long.',
            ],
            'validation messages without any status, problem+json with charset' => [
                'synthetic-400-items-only',
                DetailedServiceException::class,
                400,
                "Error 400: Bad Request\nError (documents[0].data): Only PDF documents are accepted.",
            ],
            'status per item' => [
                'order-batch-consumed',
                DetailedServiceException::class,
                400,
                "Error 400: 0 of 1 shipment successfully printed.\nThere are no customs documents for this batch ID.",
            ],
            'unauthorized' => [
                'upload-401',
                AuthenticationException::class,
                401,
                'Error 401: The credentials you provided are invalid.',
            ],
            'too large' => [
                'upload-413',
                DetailedServiceException::class,
                413,
                'Error 413: The uploaded file exceeds the maximum allowed size.',
            ],
            'rate limit' => [
                'synthetic-429',
                DetailedServiceException::class,
                429,
                'Error 429: Rate limit exceeded.',
            ],
            'rate limit, HTML body' => [
                'synthetic-429-html',
                ServiceException::class,
                429,
                'Too Many Requests',
            ],
            'rate limit, empty JSON body' => [
                'synthetic-429-empty',
                ServiceException::class,
                429,
                'Too Many Requests',
            ],
        ];
    }

    /**
     * @param class-string<ServiceException> $type
     */
    #[DataProvider('errorResponses')]
    #[Test]
    public function reasonAndStatusAreKept(string $response, string $type, int $statusCode, string $message): void
    {
        $exception = $this->catchException(RecordedResponseProvider::get($response));

        self::assertSame($type, $exception::class);
        self::assertSame($statusCode, $exception->getCode());
        self::assertSame($message, $exception->getMessage());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rateLimitResponses(): array
    {
        return [
            'JSON body' => ['synthetic-429'],
            'HTML body' => ['synthetic-429-html'],
            'empty body' => ['synthetic-429-empty'],
        ];
    }

    #[DataProvider('rateLimitResponses')]
    #[Test]
    public function retryDelayIsAvailable(string $response): void
    {
        self::assertSame(12, $this->catchException(RecordedResponseProvider::get($response))->getRetryAfter());
    }

    #[Test]
    public function retryDelayIsCalculatedFromDate(): void
    {
        $response = RecordedResponseProvider::get('synthetic-429');

        $timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');

        $date = gmdate('D, d M Y H:i:s \G\M\T', time() + 60);
        $retryAfter = $this->catchException($response->withHeader('Retry-After', $date))->getRetryAfter();

        $date = gmdate('D, d M Y H:i:s \G\M\T', time() - 60);
        $elapsed = $this->catchException($response->withHeader('Retry-After', $date))->getRetryAfter();

        date_default_timezone_set($timezone);

        self::assertGreaterThanOrEqual(58, $retryAfter);
        self::assertLessThanOrEqual(60, $retryAfter);
        self::assertSame(0, $elapsed);
    }

    #[Test]
    public function retryDelayIsNullIfUnknown(): void
    {
        $response = RecordedResponseProvider::get('synthetic-429');

        self::assertNull($this->catchException($response->withoutHeader('Retry-After'))->getRetryAfter());
        self::assertNull($this->catchException($response->withHeader('Retry-After', 'soon'))->getRetryAfter());
        self::assertNull((new ServiceException('No response'))->getRetryAfter());
    }
}
