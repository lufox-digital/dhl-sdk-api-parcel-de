<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Test\TestCase\RequestBuilder;

use Dhl\Sdk\ParcelDe\Shipping\Api\PaperlessCustomsRequestBuilderInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\ShipmentOrderRequestBuilderInterface;
use Dhl\Sdk\ParcelDe\Shipping\Http\HttpServiceFactory;
use Dhl\Sdk\ParcelDe\Shipping\RequestBuilder\ShipmentOrderRequestBuilder;
use Dhl\Sdk\ParcelDe\Shipping\Test\Provider\Http\Credentials\AuthenticationStorageProvider;
use Dhl\Sdk\ParcelDe\Shipping\Test\Provider\Http\RecordedResponseProvider;
use Http\Mock\Client;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class PaperlessCustomsTest extends TestCase
{
    private const string BATCH_ID = 'bac435b6-c56b-4fad-8a98-0e76f6f0026b';

    private function setShipmentData(ShipmentOrderRequestBuilderInterface $builder): void
    {
        $builder->setShipperAccount('33333333335301');
        $builder->setShipperAddress('My Online Shop GmbH', 'DEU', '53113', 'Bonn', 'Sträßchensweg', '10');
        $builder->setRecipientAddress('Joe Black', 'CHE', '3003', 'Bern', 'Bundesplatz', '1');
        $builder->setShipmentDetails('V53WPAK', new \DateTimeImmutable('tomorrow'));
        $builder->setPackageDetails(0.9);
        $builder->setCustomsDetails('COMMERCIAL_GOODS', 'Bonn', 9.9, invoiceNumber: '000000123');
        $builder->addExportItem(2, 'Red T-Shirt', 19.9, 0.2, '61099020', 'PRT');
    }

    #[Test]
    public function batchIdIsSentWithShipmentOrder(): void
    {
        $builder = new ShipmentOrderRequestBuilder();
        self::assertInstanceOf(PaperlessCustomsRequestBuilderInterface::class, $builder);

        $this->setShipmentData($builder);
        self::assertSame($builder, $builder->setPaperlessCustoms(self::BATCH_ID));

        $httpClient = new Client();
        $httpClient->setDefaultResponse(RecordedResponseProvider::get('order-paperless'));

        // schema validation is enabled
        $shipments = (new HttpServiceFactory($httpClient))
            ->createShipmentService(AuthenticationStorageProvider::authSuccess(), new NullLogger(), true)
            ->createShipments([$builder->create()]);

        $requestData = json_decode((string) $httpClient->getLastRequest()->getBody(), true);
        self::assertSame(['paperlessCustoms' => self::BATCH_ID], $requestData['shipments'][0]['services']);

        self::assertCount(1, $shipments);
        self::assertSame('CD530118320DE', $shipments[0]->getShipmentNumber());
        self::assertStringStartsWith('%PDF-', base64_decode($shipments[0]->getShipmentLabel()));
    }

    #[Test]
    public function batchIdIsNotReusedForNextShipmentOrder(): void
    {
        $builder = new ShipmentOrderRequestBuilder();
        $this->setShipmentData($builder);
        $builder->setPaperlessCustoms(self::BATCH_ID);
        $builder->create();

        $this->setShipmentData($builder);

        self::assertStringNotContainsString(self::BATCH_ID, (string) json_encode($builder->create()));
    }
}
