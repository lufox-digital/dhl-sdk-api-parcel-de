<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Service;

use Dhl\Sdk\ParcelDe\Shipping\Api\CustomsDocumentServiceInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\Data\CustomsDocumentBatchInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\Data\CustomsDocumentInterface;
use Dhl\Sdk\ParcelDe\Shipping\Exception\AuthenticationErrorHttpException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\DetailedErrorHttpException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\RequestValidatorException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\ServiceExceptionFactory;
use Dhl\Sdk\ParcelDe\Shipping\Service\CustomsDocumentService\CustomsDocumentBatch;
use Http\Message\MultipartStream\MultipartStreamBuilder;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

class CustomsDocumentService implements CustomsDocumentServiceInterface
{
    private const string OPERATION_CUSTOMS_DOCUMENTS = 'customs-documents';

    public function __construct(
        private readonly ClientInterface $client,
        private readonly string $baseUrl,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory
    ) {
    }

    /**
     * Check the limits of the API. The API itself does not check if the file is a PDF.
     *
     * @throws RequestValidatorException
     */
    private function validateDocument(CustomsDocumentInterface $document): void
    {
        if ($document->getDocumentType() !== CustomsDocumentInterface::DOCUMENT_TYPE_INVOICE) {
            throw new RequestValidatorException(
                sprintf('The document type "%s" is not supported.', $document->getDocumentType())
            );
        }

        if (!str_starts_with($document->getContent(), '%PDF-')) {
            throw new RequestValidatorException('The document is not a PDF file.');
        }

        if (strlen($document->getContent()) > CustomsDocumentInterface::MAX_FILE_SIZE) {
            throw new RequestValidatorException('The document exceeds the maximum file size of 1 MB.');
        }

        // the file name becomes part of a header in the request body, where it is not escaped
        if (!preg_match('/^[a-zA-Z0-9._\- ()]+$/D', $document->getFilename())) {
            throw new RequestValidatorException(
                'The file name may only contain letters (a-z, A-Z), digits, dot, underscore, hyphen, space '
                . 'and round brackets.'
            );
        }

        if (strlen($document->getFilename()) > CustomsDocumentInterface::MAX_FILENAME_LENGTH) {
            throw new RequestValidatorException(
                sprintf(
                    'The file name exceeds the maximum length of %d characters.',
                    CustomsDocumentInterface::MAX_FILENAME_LENGTH
                )
            );
        }
    }

    /**
     * @throws \JsonException
     */
    private function createBatch(string $responseJson): CustomsDocumentBatch
    {
        $responseData = \json_decode($responseJson, true, 512, JSON_THROW_ON_ERROR);
        if (empty($responseData['batchId'])) {
            throw new \UnexpectedValueException('The response does not contain a batch ID.');
        }

        $warnings = array_map(
            static fn(array $message): string => sprintf(
                '%s (%s): %s',
                $message['validationState'] ?? '',
                $message['property'] ?? '',
                $message['validationMessage'] ?? ''
            ),
            $responseData['validationMessages'] ?? []
        );

        return new CustomsDocumentBatch($responseData['batchId'], $warnings);
    }

    public function uploadDocument(CustomsDocumentInterface $document): CustomsDocumentBatchInterface
    {
        $this->validateDocument($document);

        try {
            $builder = new MultipartStreamBuilder($this->streamFactory);
            $builder->addResource('documents[0].documentType', $document->getDocumentType());
            if ($document->getReference() !== '') {
                $builder->addResource('documents[0].userDefinedReference', $document->getReference());
            }
            $builder->addResource(
                'documents[0].data',
                $document->getContent(),
                ['filename' => $document->getFilename(), 'headers' => ['Content-Type' => 'application/pdf']]
            );

            $httpRequest = $this->requestFactory
                ->createRequest('POST', sprintf('%s/%s', $this->baseUrl, self::OPERATION_CUSTOMS_DOCUMENTS))
                ->withHeader('Content-Type', sprintf('multipart/form-data; boundary="%s"', $builder->getBoundary()))
                ->withBody($builder->build());

            $response = $this->client->sendRequest($httpRequest);

            return $this->createBatch((string) $response->getBody());
        } catch (AuthenticationErrorHttpException $exception) {
            throw ServiceExceptionFactory::createAuthenticationException($exception);
        } catch (DetailedErrorHttpException $exception) {
            throw ServiceExceptionFactory::createDetailedServiceException($exception);
        } catch (\Throwable $exception) {
            throw ServiceExceptionFactory::createServiceException($exception);
        }
    }
}
