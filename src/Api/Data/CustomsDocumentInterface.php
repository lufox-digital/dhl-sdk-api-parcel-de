<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Api\Data;

/**
 * A customs document to be uploaded before the shipment order is created.
 *
 * @api
 */
interface CustomsDocumentInterface
{
    public const DOCUMENT_TYPE_INVOICE = 'Invoice';

    /**
     * Maximum size of the document in bytes.
     */
    public const MAX_FILE_SIZE = 1048576;

    /**
     * Maximum length of the file name in characters, including the extension.
     */
    public const MAX_FILENAME_LENGTH = 60;

    /**
     * The API currently accepts invoices only (commercial or proforma invoice).
     */
    public function getDocumentType(): string;

    /**
     * Letters (a-z, A-Z), digits, dot, underscore, hyphen, space and round brackets are allowed.
     */
    public function getFilename(): string;

    /**
     * The PDF file content, not encoded.
     */
    public function getContent(): string;

    /**
     * Customer-defined reference, e.g. the invoice number. Empty if not used.
     *
     * The API cuts references longer than 60 characters and returns a warning.
     */
    public function getReference(): string;
}
