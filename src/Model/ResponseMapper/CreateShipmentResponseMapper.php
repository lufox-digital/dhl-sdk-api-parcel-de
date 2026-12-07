<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Model\ResponseMapper;

use Dhl\Sdk\ParcelDe\Shipping\Api\Data\ShipmentInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\Data\ShipmentOrderResultInterface;
use Dhl\Sdk\ParcelDe\Shipping\Model\ResponseType\Item;
use Dhl\Sdk\ParcelDe\Shipping\Model\ResponseType\Label;
use Dhl\Sdk\ParcelDe\Shipping\Model\ShipmentResponse;
use Dhl\Sdk\ParcelDe\Shipping\Service\ShipmentService\Shipment;
use Dhl\Sdk\ParcelDe\Shipping\Service\ShipmentService\ShipmentOrderResult;

class CreateShipmentResponseMapper
{
    use ValidationMessageTrait;

    private function createShipment(int $index, Item $item): Shipment
    {
        return new Shipment(
            $index,
            $item->getShipmentNo() ?? '',
            $item->getReturnShipmentNo() ?? '',
            $item->getLabel() instanceof Label ? (string) $item->getLabel()->getB64() : '',
            $item->getReturnLabel() instanceof Label ? (string) $item->getReturnLabel()->getB64() : '',
            $item->getCustomsDoc() instanceof Label ? (string) $item->getCustomsDoc()->getB64() : '',
            $item->getCodLabel() instanceof Label ? (string) $item->getCodLabel()->getB64() : ''
        );
    }

    /**
     * Map the webservice data structure to response objects suitable for third-party consumption.
     *
     * @return ShipmentInterface[]
     */
    public function map(ShipmentResponse $response): array
    {
        $results = [];

        foreach ($response->getItems() as $index => $item) {
            if ($item->getStatus()->getStatusCode() !== 200) {
                // validation error occurred that did not lead to an exception. no label was created.
                continue;
            }

            $results[] = $this->createShipment($index, $item);
        }

        return $results;
    }

    /**
     * Map the webservice data structure to one result per shipment order, including rejected ones.
     *
     * @return ShipmentOrderResultInterface[]
     */
    public function mapOrderResults(ShipmentResponse $response): array
    {
        $results = [];

        foreach ($response->getItems() as $index => $item) {
            $message = $this->formatValidationMessages($item);

            if ($item->getStatus()->getStatusCode() === 200) {
                $results[] = new ShipmentOrderResult($index, $this->createShipment($index, $item), $message);
                continue;
            }

            // DHL's reason is the status detail and the validation messages, either may be missing
            $status = $item->getStatus();
            $reason = implode("\n", array_filter([(string) $status->getDetail(), $message]));
            $results[] = new ShipmentOrderResult($index, null, $reason ?: $status->getTitle());
        }

        return $results;
    }
}
