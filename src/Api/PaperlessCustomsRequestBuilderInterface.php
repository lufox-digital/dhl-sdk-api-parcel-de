<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Api;

/**
 * Request builder for shipment orders with paperless customs clearance.
 *
 * A separate interface, so that existing implementations of ShipmentOrderRequestBuilderInterface remain valid.
 *
 * @api
 */
interface PaperlessCustomsRequestBuilderInterface extends ShipmentOrderRequestBuilderInterface
{
    /**
     * Use the uploaded customs document instead of attaching customs documents to the parcel.
     *
     * @see CustomsDocumentServiceInterface::uploadDocument()
     *
     * @param string $batchId Batch ID of the uploaded document, can be used for one shipment only.
     */
    public function setPaperlessCustoms(string $batchId): PaperlessCustomsRequestBuilderInterface;
}
