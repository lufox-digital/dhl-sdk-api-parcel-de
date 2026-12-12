<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Test\TestCase\Service;

use Dhl\Sdk\ParcelDe\Shipping\Api\Data\ShipmentOrderResultInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\ShipmentOrderServiceInterface;
use Dhl\Sdk\ParcelDe\Shipping\Exception\DetailedServiceException;
use Dhl\Sdk\ParcelDe\Shipping\Http\HttpServiceFactory;
use Dhl\Sdk\ParcelDe\Shipping\Service\ShipmentService\OrderConfiguration;
use Dhl\Sdk\ParcelDe\Shipping\Test\Provider\Http\Credentials\AuthenticationStorageProvider;
use Dhl\Sdk\ParcelDe\Shipping\Test\Provider\Http\ShipmentOrder\ShipmentRequestProvider;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Mock\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\Test\TestLogger;

/**
 * Creating shipment orders reports the outcome of each order: the created shipment, or DHL's reason for
 * rejecting it. Rejected orders in a batch neither hide the created ones nor share one combined message.
 */
class CreateShipmentOrdersTest extends TestCase
{
    private const string MAX_WEIGHT = 'Error (details.weight): Maximum weight is 1 kg for a Kleinpaket – merchandise '
        . 'shipment. Shipments up to 31,5 kg weight can be sent as DHL Paket';

    private const string ADDRESS_WARNINGS = "Warning (shipper): The house number entered could not be found.\n"
        . 'Warning (consignee): The city entered does not match the postcode. The shipment is not codeable.';

    private function createService(int $statusCode, string $responseFile): ShipmentOrderServiceInterface
    {
        $responseFactory = Psr17FactoryDiscovery::findResponseFactory();
        $streamFactory = Psr17FactoryDiscovery::findStreamFactory();
        $body = (string) \file_get_contents(__DIR__ . '/../../Provider/_files/createshipment/' . $responseFile);

        $httpClient = new Client();
        $httpClient->setDefaultResponse(
            $responseFactory
                ->createResponse($statusCode)
                ->withHeader('Content-Type', 'application/json')
                ->withBody($streamFactory->createStream($body))
        );

        $service = HttpServiceFactory::withSchemaValidationDisabled($httpClient, Client::class)
            ->createShipmentService(AuthenticationStorageProvider::authSuccess(), new TestLogger(), true);
        self::assertInstanceOf(ShipmentOrderServiceInterface::class, $service);

        return $service;
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: int, 3: array<int, array{0: string|null, 1: string}>}>
     */
    public static function outcomeProvider(): array
    {
        // expected per request index: [shipment number or null if rejected, DHL message]
        return [
            'single order created' => [200, 'singleShipmentSuccess.json', 1, [
                0 => ['0034043333301010000010001', ''],
            ]],
            'all orders created' => [207, 'multiShipmentSuccess.json', 2, [
                0 => ['0034043333301010000010002', ''],
                1 => ['0034043333301010000010003', ''],
            ]],
            'created with warnings' => [207, 'multiShipmentValidationWarning.json', 2, [
                0 => ['0034043333301010000010005', self::ADDRESS_WARNINGS],
                1 => ['0034043333301010000010006', self::ADDRESS_WARNINGS],
            ]],
            'one of two rejected (sandbox)' => [207, 'multiShipmentPartialRejection.json', 2, [
                0 => ['0034043333362010008687776', ''],
                1 => [null, self::MAX_WEIGHT],
            ]],
            'first of two rejected, second created' => [207, 'multiShipmentFirstRejected.json', 2, [
                0 => [null, self::MAX_WEIGHT],
                1 => ['0034043333362010008687776', ''],
            ]],
            'rejected with detail and a message without property' => [207, 'multiShipmentRejectionDetail.json', 2, [
                0 => ['0034043333301010000010007', ''],
                1 => [null, "The shipment could not be created.\n"
                    . "Error: The product is not available for the billing number.\n"
                    . 'Error (details.weight): The weight is too high.'],
            ]],
            'one of two rejected without messages' => [207, 'multiShipmentPartialError.json', 2, [
                0 => ['0034043333301010000010004', ''],
                1 => [null, 'General Shipment Backend Error'],
            ]],
            'all of two rejected (sandbox)' => [207, 'multiShipmentRejection.json', 2, [
                0 => [null, self::MAX_WEIGHT],
                1 => [null, "Error (details.dim): The length entered is too long.\n"
                    . "Error (details.dim): The height entered is too high.\n"
                    . 'Error (details.dim): The width entered is too wide.'],
            ]],
            // the warnings are DHL's reason, e.g. a shipment that must be codeable but is not
            'single order rejected with warnings only' => [400, 'singleShipmentValidationError.json', 1, [
                0 => [null, self::ADDRESS_WARNINGS],
            ]],
        ];
    }

    /**
     * @param array<int, array{0: string|null, 1: string}> $expected
     */
    #[DataProvider('outcomeProvider')]
    #[Test]
    public function eachOrderReportsItsOutcome(
        int $statusCode,
        string $responseFile,
        int $orderCount,
        array $expected
    ): void {
        $orders = $orderCount === 1
            ? ShipmentRequestProvider::createSingleShipmentSuccess()
            : ShipmentRequestProvider::createMultiShipmentPartialSuccess();

        $results = $this->createService($statusCode, $responseFile)
            ->createShipmentOrders($orders, new OrderConfiguration());

        $actual = array_map(
            static fn (ShipmentOrderResultInterface $result): array => [
                $result->getRequestIndex(),
                $result->getShipment()?->getShipmentNumber(),
                $result->getMessage(),
            ],
            $results
        );
        $expectedResults = array_map(
            static fn (int $index, array $outcome): array => [$index, $outcome[0], $outcome[1]],
            array_keys($expected),
            $expected
        );

        self::assertSame($expectedResults, $actual);
    }

    #[Test]
    public function createdShipmentCarriesItsLabel(): void
    {
        $results = $this->createService(207, 'multiShipmentPartialRejection.json')
            ->createShipmentOrders(ShipmentRequestProvider::createMultiShipmentPartialSuccess());

        self::assertSame(0, $results[0]->getShipment()?->getRequestIndex());
        self::assertSame('JVBERi0xLjQK', $results[0]->getShipment()->getShipmentLabel());
    }

    /**
     * Without an outcome per order (here: technical errors per property path), the call fails as a whole.
     */
    #[Test]
    public function requestErrorWithoutOrderOutcomesThrows(): void
    {
        $this->expectException(DetailedServiceException::class);
        $this->expectExceptionCode(400);

        $this->createService(400, 'multiShipmentSchemaError.json')
            ->createShipmentOrders(ShipmentRequestProvider::createMultiShipmentPartialSuccess());
    }
}
