<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Exception;

use Http\Client\Exception\HttpException;

/**
 * Class ServiceException
 *
 * Generic SDK exception, can be used to catch any SDK exception
 * in cases where the exact type does not matter. Exception messages
 * are suitable for logging. If the web service sent an error response,
 * the exception code is the HTTP status code.
 *
 * @api
 */
class ServiceException extends \Exception
{
    /**
     * Seconds to wait before the next request, as demanded by the web service (header "Retry-After").
     *
     * Usually sent along with status code 429 (rate limit exceeded). The SDK does not wait or retry.
     *
     * @return int|null Null if the web service did not specify a delay.
     */
    public function getRetryAfter(): ?int
    {
        $previous = $this->getPrevious();
        if (!$previous instanceof HttpException) {
            return null;
        }

        $retryAfter = trim($previous->getResponse()->getHeaderLine('Retry-After'));
        if (ctype_digit($retryAfter)) {
            return (int) $retryAfter;
        }

        $date = \DateTimeImmutable::createFromFormat('D, d M Y H:i:s T', $retryAfter);

        return $date ? max(0, $date->getTimestamp() - time()) : null;
    }
}
