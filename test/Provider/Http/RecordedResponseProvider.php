<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Test\Provider\Http;

use Http\Discovery\Psr17FactoryDiscovery;
use Psr\Http\Message\ResponseInterface;

/**
 * Replays raw HTTP responses (status line, headers, body) of the customs document upload and related orders.
 *
 * The files were recorded from the DHL sandbox on 2026-12-02, without cookies. Files named "synthetic-*" were
 * written by hand after the API specification, as the sandbox did not produce these responses.
 */
class RecordedResponseProvider
{
    public static function get(string $name): ResponseInterface
    {
        $message = (string) \file_get_contents(__DIR__ . "/../_files/customsdocument/$name.http");
        [$head, $body] = explode("\n\n", str_replace("\r\n", "\n", $message), 2);
        $headerLines = explode("\n", $head);
        $statusCode = (int) explode(' ', array_shift($headerLines))[1];

        $response = Psr17FactoryDiscovery::findResponseFactory()->createResponse($statusCode);
        foreach ($headerLines as $headerLine) {
            [$headerName, $value] = explode(':', $headerLine, 2);
            $response = $response->withAddedHeader($headerName, trim($value));
        }

        return $response->withBody(Psr17FactoryDiscovery::findStreamFactory()->createStream($body));
    }
}
