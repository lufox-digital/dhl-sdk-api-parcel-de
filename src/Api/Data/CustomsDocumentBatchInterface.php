<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Api\Data;

/**
 * Result of a customs document upload.
 *
 * @api
 */
interface CustomsDocumentBatchInterface
{
    /**
     * Identifies the uploaded document in the shipment order. Can be used for one shipment only.
     *
     * @see \Dhl\Sdk\ParcelDe\Shipping\Api\PaperlessCustomsRequestBuilderInterface::setPaperlessCustoms()
     */
    public function getBatchId(): string;

    /**
     * Messages of the API regarding an accepted document, e.g. cut values.
     *
     * @return string[]
     */
    public function getWarnings(): array;
}
