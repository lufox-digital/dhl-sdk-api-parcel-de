<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Http\ClientPlugin;

use Dhl\Sdk\ParcelDe\Shipping\Exception\AuthenticationErrorHttpException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\DetailedErrorHttpException;
use Http\Client\Common\Plugin;
use Http\Client\Exception\HttpException;
use Http\Promise\Promise;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Class OrderErrorPlugin
 *
 * On request errors, throw an HTTP exception with message extracted from response.
 */
final class OrderErrorPlugin implements Plugin
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /**
     * Read the JSON response body. Returns NULL if the response does not contain a detailed error response.
     *
     * @return mixed[]|null
     */
    private function getResponseData(ResponseInterface $response): ?array
    {
        $mediaType = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0]));
        if (!in_array($mediaType, ['application/json', 'application/problem+json'], true)) {
            return null;
        }

        $responseData = \json_decode((string) $response->getBody(), true);

        return is_array($responseData) ? $responseData : null;
    }

    private function createTechnicalErrorMessage(string $propertyPath, string $message): string
    {
        return sprintf('%s: %s', $propertyPath, $message);
    }

    /**
     * @param string[][] $itemMessages
     */
    private function formatValidationMessages(array $itemMessages): string
    {
        $itemMessages = array_map(
            function (array $itemMessage): string {
                if (!isset($itemMessage['property'])) {
                    return sprintf(
                        '%s: %s',
                        $itemMessage['validationState'],
                        $itemMessage['validationMessage']
                    );
                }
                return sprintf(
                    '%s (%s): %s',
                    $itemMessage['validationState'],
                    $itemMessage['property'],
                    $itemMessage['validationMessage']
                );
            },
            $itemMessages
        );

        return implode("\n", $itemMessages);
    }

    /**
     * @param string[]|int[] $itemStatus
     * @param string[][] $itemMessages
     */
    private function createValidationErrorMessage(array $itemStatus, array $itemMessages): string
    {
        $message = '';

        if ($itemStatus['statusCode'] === 200) {
            return $message;
        }

        $message .= $itemStatus['detail'] ?? $itemStatus['title'];

        if ($itemMessages === []) {
            return $message;
        }

        return $message . "\n" . $this->formatValidationMessages($itemMessages);
    }

    /**
     * Try to extract the error message from the response. If not possible, return the reason phrase.
     *
     * The API reports errors either as items with an overall status or as a status at top level, without items.
     *
     * @param mixed[] $responseData
     */
    private function createErrorMessage(array $responseData, ResponseInterface $response): string
    {
        $items = $responseData['items'] ?? [];
        $status = is_array($responseData['status'] ?? null) ? $responseData['status'] : $responseData;
        $detail = $status['detail'] ?? $status['title'] ?? '';

        if ($items === [] && $detail === '') {
            return $response->getReasonPhrase();
        }

        $messages = array_map(
            function (array $responseItem): string {
                if (isset($responseItem['propertyPath'], $responseItem['message'])) {
                    $message = $this->createTechnicalErrorMessage(
                        $responseItem['propertyPath'],
                        $responseItem['message']
                    );
                } elseif (isset($responseItem['sstatus'])) {
                    $message = $this->createValidationErrorMessage(
                        $responseItem['sstatus'],
                        $responseItem['validationMessages'] ?? []
                    );
                } elseif (isset($responseItem['validationMessages'])) {
                    $message = $this->formatValidationMessages($responseItem['validationMessages']);
                } else {
                    $message = '';
                }

                if ($message && isset($responseItem['shipmentNo'])) {
                    $message = sprintf('[%s] %s', $responseItem['shipmentNo'], $message);
                } elseif ($message && isset($responseItem['requestIndex'])) {
                    $message = sprintf('[%s] %s', $responseItem['requestIndex'], $message);
                }

                return $message;
            },
            $items
        );

        $messages = array_filter($messages);
        sort($messages);

        array_unshift(
            $messages,
            sprintf(
                'Error %s: %s',
                $status['statusCode'] ?? $response->getStatusCode(),
                $detail ?: $response->getReasonPhrase()
            )
        );

        return implode("\n", $messages);
    }

    /**
     *
     * @param callable(RequestInterface): Promise $next
     * @param callable(RequestInterface): Promise $first
     */
    public function handleRequest(RequestInterface $request, callable $next, callable $first): Promise
    {
        /** @var Promise $promise */
        $promise = $next($request);
        $fnFulfilled = function (ResponseInterface $response) use ($request): ResponseInterface {
            $statusCode = $response->getStatusCode();

            $responseData = $this->getResponseData($response);

            if ($responseData === null) {
                if ($statusCode === 401 || $statusCode === 403) {
                    $errorMessage = 'Authentication failed. Please check your access credentials.';
                    throw new AuthenticationErrorHttpException($errorMessage, $request, $response);
                }

                if ($statusCode >= 400 && $statusCode < 600) {
                    throw new HttpException($response->getReasonPhrase(), $request, $response);
                }
            } else {
                $errorMessage = $this->createErrorMessage($responseData, $response);

                if ($statusCode === 401 || $statusCode === 403) {
                    throw new AuthenticationErrorHttpException($errorMessage, $request, $response);
                }

                if ($statusCode >= 400 && $statusCode < 600) {
                    throw new DetailedErrorHttpException($errorMessage, $request, $response);
                }

                if ($statusCode === 207) {
                    $itemStatus = array_unique(
                        array_map(
                            fn(array $responseItem) => $responseItem['sstatus']['statusCode'],
                            $responseData['items']
                        )
                    );
                    if (!in_array(200, $itemStatus)) {
                        // all failed
                        throw new DetailedErrorHttpException($errorMessage, $request, $response);
                    }

                    if (count($itemStatus) > 1) {
                        // some failed
                        $this->logger->error($errorMessage);
                    }
                }
            }

            // no error
            return $response;
        };

        return $promise->then($fnFulfilled);
    }
}
