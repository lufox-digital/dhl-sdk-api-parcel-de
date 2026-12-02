<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Api;

use Dhl\Sdk\ParcelDe\Shipping\Api\Data\AuthenticationStorageInterface;
use Dhl\Sdk\ParcelDe\Shipping\Exception\ServiceException;
use Psr\Log\LoggerInterface;

/**
 * A separate interface, so that existing implementations of ServiceFactoryInterface remain valid.
 *
 * @api
 */
interface CustomsDocumentServiceFactoryInterface
{
    /**
     * Create the service instance able to upload customs documents.
     *
     * @throws ServiceException
     */
    public function createCustomsDocumentService(
        AuthenticationStorageInterface $authStorage,
        LoggerInterface $logger,
        bool $sandboxMode = false
    ): CustomsDocumentServiceInterface;
}
