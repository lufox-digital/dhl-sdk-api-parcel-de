<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Test\TestCase\Service;

use Dhl\Sdk\ParcelDe\Shipping\Api\ShipmentServiceInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

class ShipmentLimitTest extends TestCase
{
    /**
     * Assert that the published shipments limit matches the bundled API schema.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function limitMatchesSchema(): void
    {
        $schema = Yaml::parseFile(__DIR__ . '/../../../src/Http/ClientPlugin/parcel-de-shipping-v2.1.14.yaml');
        $maxItems = $schema['components']['schemas']['ShipmentOrderRequest']['properties']['shipments']['maxItems'];

        self::assertSame($maxItems, ShipmentServiceInterface::MAX_SHIPMENTS_PER_REQUEST);
    }
}
