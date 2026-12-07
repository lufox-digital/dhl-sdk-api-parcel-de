<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Api\Data;

/**
 * Outcome of one shipment order sent to the create operation.
 *
 * @api
 */
interface ShipmentOrderResultInterface
{
    /**
     * Position of the shipment order in the request.
     */
    public function getRequestIndex(): int;

    /**
     * The created shipment, or null if DHL rejected the shipment order.
     */
    public function getShipment(): ?ShipmentInterface;

    /**
     * DHL's validation messages for the shipment order, one per line.
     *
     * For a rejected shipment order, this is the reason for the rejection. For a created shipment,
     * it holds warnings, if any.
     */
    public function getMessage(): string;
}
