<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Api;

use Dhl\Sdk\ParcelDe\Shipping\Api\Data\CustomsDocumentBatchInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\Data\CustomsDocumentInterface;
use Dhl\Sdk\ParcelDe\Shipping\Exception\AuthenticationException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\DetailedServiceException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\RequestValidatorException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\ServiceException;

/**
 * @api
 */
interface CustomsDocumentServiceInterface
{
    /**
     * Upload a customs document for one shipment, to be referenced in the shipment order.
     *
     * If the rate limit is exceeded, the exception code is 429 and ServiceException::getRetryAfter()
     * returns the delay demanded by the API, if any.
     *
     * @throws RequestValidatorException If the document is invalid. No request is sent.
     * @throws AuthenticationException
     * @throws DetailedServiceException
     * @throws ServiceException
     */
    public function uploadDocument(CustomsDocumentInterface $document): CustomsDocumentBatchInterface;
}
