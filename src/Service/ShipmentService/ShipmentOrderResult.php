<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Service\ShipmentService;

use Dhl\Sdk\ParcelDe\Shipping\Api\Data\ShipmentInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\Data\ShipmentOrderResultInterface;

class ShipmentOrderResult implements ShipmentOrderResultInterface
{
    public function __construct(
        private readonly int $requestIndex,
        private readonly ?ShipmentInterface $shipment,
        private readonly string $message
    ) {
    }

    public function getRequestIndex(): int
    {
        return $this->requestIndex;
    }

    public function getShipment(): ?ShipmentInterface
    {
        return $this->shipment;
    }

    public function getMessage(): string
    {
        return $this->message;
    }
}
