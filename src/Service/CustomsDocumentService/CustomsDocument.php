<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Service\CustomsDocumentService;

use Dhl\Sdk\ParcelDe\Shipping\Api\Data\CustomsDocumentInterface;

class CustomsDocument implements CustomsDocumentInterface
{
    public function __construct(
        private readonly string $content,
        private readonly string $filename,
        private readonly string $reference = '',
        private readonly string $documentType = CustomsDocumentInterface::DOCUMENT_TYPE_INVOICE
    ) {
    }

    public function getDocumentType(): string
    {
        return $this->documentType;
    }

    public function getFilename(): string
    {
        return $this->filename;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getReference(): string
    {
        return $this->reference;
    }
}
