<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Http;

use Dhl\Sdk\ParcelDe\Shipping\Api\CustomsDocumentServiceFactoryInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\CustomsDocumentServiceInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\Data\AuthenticationStorageInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\ServiceFactoryInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\ShipmentServiceInterface;
use Dhl\Sdk\ParcelDe\Shipping\Exception\ServiceExceptionFactory;
use Dhl\Sdk\ParcelDe\Shipping\Http\ClientPlugin\OrderErrorPlugin;
use Dhl\Sdk\ParcelDe\Shipping\Http\ClientPlugin\RequestValidatorPlugin;
use Dhl\Sdk\ParcelDe\Shipping\Model\ResponseMapper\CreateShipmentResponseMapper;
use Dhl\Sdk\ParcelDe\Shipping\Model\ResponseMapper\DeleteShipmentResponseMapper;
use Dhl\Sdk\ParcelDe\Shipping\Model\ResponseMapper\ValidateShipmentResponseMapper;
use Dhl\Sdk\ParcelDe\Shipping\Serializer\JsonSerializer;
use Dhl\Sdk\ParcelDe\Shipping\Service\CustomsDocumentService;
use Dhl\Sdk\ParcelDe\Shipping\Service\ShipmentService;
use Http\Client\Common\Plugin;
use Http\Client\Common\Plugin\AuthenticationPlugin;
use Http\Client\Common\Plugin\ContentLengthPlugin;
use Http\Client\Common\Plugin\HeaderDefaultsPlugin;
use Http\Client\Common\Plugin\LoggerPlugin;
use Http\Client\Common\PluginClient;
use Http\Discovery\Exception\NotFoundException;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Message\Authentication\BasicAuth;
use Http\Message\Formatter\FullHttpMessageFormatter;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;

class HttpServiceFactory implements ServiceFactoryInterface, CustomsDocumentServiceFactoryInterface
{
    /**
     * Bodies not to be logged: PDF files, even if printable, and other binary data.
     */
    private const string LOG_OMIT_BODY_REGEX = '/%PDF-|[\x00-\x09\x0C\x0E-\x1F\x7F]/';

    private bool $schemaValidation = true;

    public function __construct(private readonly ClientInterface $httpClient, private readonly string $userAgent = '')
    {
    }

    public static function withSchemaValidationDisabled(ClientInterface $httpClient, string $userAgent = ''): self
    {
        $factory = new self($httpClient, $userAgent);
        $factory->schemaValidation = false;
        return $factory;
    }

    private function getUserAgent(): string
    {
        if ($this->userAgent !== '') {
            return $this->userAgent;
        }

        if (!class_exists('\\' . \Composer\InstalledVersions::class)) {
            return 'dhl-sdk-api-bcs';
        }

        try {
            return 'dhl-sdk-api-bcs/' . \Composer\InstalledVersions::getVersion('dhl/sdk-api-bcs');
        } catch (\OutOfBoundsException) {
            return 'dhl-sdk-api-bcs';
        }
    }

    /**
     * @param Plugin[] $requestPlugins Plugins to process the complete request before it is logged and sent.
     */
    private function createClient(
        AuthenticationStorageInterface $authStorage,
        LoggerInterface $logger,
        array $requestPlugins = []
    ): ClientInterface {
        $userAuth = new BasicAuth($authStorage->getUser(), $authStorage->getPassword());

        $headers = [
            'Accept' => 'application/json, application/problem+json',
            'Content-Type' => 'application/json',
            'User-Agent' => $this->getUserAgent(),
            'dhl-api-key' => $authStorage->getApiKey(),
        ];

        return new PluginClient(
            $this->httpClient,
            [
                new HeaderDefaultsPlugin($headers),
                new AuthenticationPlugin($userAuth),
                new ContentLengthPlugin(),
                ...$requestPlugins,
                new LoggerPlugin($logger, new FullHttpMessageFormatter(null, self::LOG_OMIT_BODY_REGEX)),
                new OrderErrorPlugin($logger),
            ]
        );
    }

    public function createShipmentService(
        AuthenticationStorageInterface $authStorage,
        LoggerInterface $logger,
        bool $sandboxMode = false
    ): ShipmentServiceInterface {
        $client = $this->createClient(
            $authStorage,
            $logger,
            [new RequestValidatorPlugin($logger, $this->schemaValidation)]
        );

        try {
            $requestFactory = Psr17FactoryDiscovery::findRequestFactory();
            $streamFactory = Psr17FactoryDiscovery::findStreamFactory();
        } catch (NotFoundException $exception) {
            throw ServiceExceptionFactory::createServiceException($exception);
        }

        return new ShipmentService(
            $client,
            $sandboxMode ? self::BASE_URL_SANDBOX : self::BASE_URL_PRODUCTION,
            new JsonSerializer(),
            new ValidateShipmentResponseMapper(),
            new CreateShipmentResponseMapper(),
            new DeleteShipmentResponseMapper(),
            $requestFactory,
            $streamFactory
        );
    }

    /**
     * The request is not validated against the API schema, as the validator does not support multipart requests.
     */
    public function createCustomsDocumentService(
        AuthenticationStorageInterface $authStorage,
        LoggerInterface $logger,
        bool $sandboxMode = false
    ): CustomsDocumentServiceInterface {
        try {
            return new CustomsDocumentService(
                $this->createClient($authStorage, $logger),
                $sandboxMode ? self::BASE_URL_SANDBOX : self::BASE_URL_PRODUCTION,
                Psr17FactoryDiscovery::findRequestFactory(),
                Psr17FactoryDiscovery::findStreamFactory()
            );
        } catch (NotFoundException $exception) {
            throw ServiceExceptionFactory::createServiceException($exception);
        }
    }
}
