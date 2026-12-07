<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Api;

use Dhl\Sdk\ParcelDe\Shipping\Api\Data\OrderConfigurationInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\Data\ShipmentOrderResultInterface;
use Dhl\Sdk\ParcelDe\Shipping\Exception\AuthenticationException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\DetailedServiceException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\ServiceException;

/**
 * Shipment service that reports the outcome of each shipment order.
 *
 * A separate interface, so that existing implementations of ShipmentServiceInterface remain valid.
 *
 * @api
 */
interface ShipmentOrderServiceInterface extends ShipmentServiceInterface
{
    /**
     * Create shipments and report the outcome of each shipment order.
     *
     * Unlike createShipments(), shipment orders rejected by DHL are returned with DHL's reason instead
     * of being left out, and a batch in which all shipment orders are rejected does not throw.
     *
     * @param \stdClass[] $shipmentOrders
     *
     * @return ShipmentOrderResultInterface[] One result per shipment order, in request order.
     *
     * @throws AuthenticationException
     * @throws DetailedServiceException If DHL rejects the request without an outcome per shipment order.
     * @throws ServiceException
     */
    public function createShipmentOrders(
        array $shipmentOrders,
        ?OrderConfigurationInterface $configuration = null
    ): array;
}
