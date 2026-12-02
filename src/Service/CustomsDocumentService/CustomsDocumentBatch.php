<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Service\CustomsDocumentService;

use Dhl\Sdk\ParcelDe\Shipping\Api\Data\CustomsDocumentBatchInterface;

class CustomsDocumentBatch implements CustomsDocumentBatchInterface
{
    /**
     * @param string[] $warnings
     */
    public function __construct(private readonly string $batchId, private readonly array $warnings)
    {
    }

    public function getBatchId(): string
    {
        return $this->batchId;
    }

    public function getWarnings(): array
    {
        return $this->warnings;
    }
}
