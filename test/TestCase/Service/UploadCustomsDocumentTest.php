<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Test\TestCase\Service;

use Dhl\Sdk\ParcelDe\Shipping\Api\CustomsDocumentServiceFactoryInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\CustomsDocumentServiceInterface;
use Dhl\Sdk\ParcelDe\Shipping\Api\Data\CustomsDocumentInterface;
use Dhl\Sdk\ParcelDe\Shipping\Exception\AuthenticationException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\DetailedServiceException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\RequestValidatorException;
use Dhl\Sdk\ParcelDe\Shipping\Exception\ServiceException;
use Dhl\Sdk\ParcelDe\Shipping\Http\HttpServiceFactory;
use Dhl\Sdk\ParcelDe\Shipping\Service\CustomsDocumentService\CustomsDocument;
use Dhl\Sdk\ParcelDe\Shipping\Service\ServiceFactory;
use Dhl\Sdk\ParcelDe\Shipping\Test\Provider\Http\Credentials\AuthenticationStorageProvider;
use Dhl\Sdk\ParcelDe\Shipping\Test\Provider\Http\RecordedResponseProvider;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Mock\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\Test\TestLogger;
use Riverline\MultiPartParser\Converters\PSR7;

class UploadCustomsDocumentTest extends TestCase
{
    private const string PDF = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n1 0 obj\n<<>>\nendobj\r\n%%EOF\n";

    private Client $httpClient;

    private TestLogger $logger;

    protected function setUp(): void
    {
        $this->httpClient = new Client();
        $this->logger = new TestLogger();
    }

    private function createService(string $response, bool $sandboxMode = true): CustomsDocumentServiceInterface
    {
        $this->httpClient->setDefaultResponse(RecordedResponseProvider::get($response));

        return (new HttpServiceFactory($this->httpClient, 'test-agent'))->createCustomsDocumentService(
            AuthenticationStorageProvider::authSuccess(),
            $this->logger,
            $sandboxMode
        );
    }

    private function getLastRequest(): RequestInterface
    {
        $request = $this->httpClient->getLastRequest();
        self::assertInstanceOf(RequestInterface::class, $request);

        return $request;
    }

    #[Test]
    public function documentIsSentAsMultipartForm(): void
    {
        $this->createService('upload-201')->uploadDocument(new CustomsDocument(self::PDF, 'invoice.pdf', '000000123'));

        $request = $this->getLastRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame(
            'https://api-sandbox.dhl.com/parcel/de/shipping/v2/customs-documents',
            (string) $request->getUri()
        );
        self::assertStringStartsWith('multipart/form-data; boundary=', $request->getHeaderLine('Content-Type'));
        self::assertSame((string) strlen((string) $request->getBody()), $request->getHeaderLine('Content-Length'));

        $form = PSR7::convert($request);
        self::assertCount(3, $form->getParts());

        [$type] = $form->getPartsByName('documents[0].documentType');
        self::assertSame('Invoice', $type->getBody());

        [$reference] = $form->getPartsByName('documents[0].userDefinedReference');
        self::assertSame('000000123', $reference->getBody());

        [$data] = $form->getPartsByName('documents[0].data');
        self::assertSame(self::PDF, $data->getBody());
        self::assertSame('invoice.pdf', $data->getFileName());
        self::assertSame('application/pdf', $data->getHeader('Content-Type'));
    }

    #[Test]
    public function requestHeadersMatchShipmentService(): void
    {
        $this->createService('upload-201')->uploadDocument(new CustomsDocument(self::PDF, 'invoice.pdf'));
        $uploadRequest = $this->getLastRequest();

        $this->httpClient->setDefaultResponse(RecordedResponseProvider::get('order-paperless'));
        (new HttpServiceFactory($this->httpClient, 'test-agent'))
            ->createShipmentService(AuthenticationStorageProvider::authSuccess(), $this->logger, true)
            ->cancelShipments(['0034043333301010000010001']);
        $orderRequest = $this->getLastRequest();

        foreach (['Accept', 'User-Agent', 'dhl-api-key', 'Authorization'] as $header) {
            self::assertNotSame('', $uploadRequest->getHeaderLine($header));
            self::assertSame($orderRequest->getHeaderLine($header), $uploadRequest->getHeaderLine($header));
        }
    }

    #[Test]
    public function productionEndpointIsUsed(): void
    {
        $this->createService('upload-201', false)->uploadDocument(new CustomsDocument(self::PDF, 'invoice.pdf'));

        self::assertSame(
            'https://api-eu.dhl.com/parcel/de/shipping/v2/customs-documents',
            (string) $this->getLastRequest()->getUri()
        );
    }

    #[Test]
    public function emptyReferenceIsNotSent(): void
    {
        $this->createService('upload-201')->uploadDocument(new CustomsDocument(self::PDF, 'invoice.pdf'));

        self::assertCount(2, PSR7::convert($this->getLastRequest())->getParts());
    }

    #[Test]
    public function batchIdIsReturned(): void
    {
        $batch = $this->createService('upload-201')->uploadDocument(new CustomsDocument(self::PDF, 'invoice.pdf'));

        self::assertSame('bac435b6-c56b-4fad-8a98-0e76f6f0026b', $batch->getBatchId());
        self::assertSame([], $batch->getWarnings());
    }

    #[Test]
    public function warningsAreReturned(): void
    {
        $batch = $this->createService('upload-warning')->uploadDocument(
            new CustomsDocument(self::PDF, 'invoice.pdf', str_repeat('1234567890', 7))
        );

        self::assertSame('bee6ce9a-0faf-48af-8173-8acd962c8b21', $batch->getBatchId());
        self::assertSame(
            [
                'Warning (documents[0].userDefinedReference): '
                . 'UserDefinedReference must be at maximum 60 characters long.',
            ],
            $batch->getWarnings()
        );
    }

    #[Test]
    public function missingBatchIdIsAnError(): void
    {
        $service = $this->createService('upload-201');
        $this->httpClient->setDefaultResponse(
            RecordedResponseProvider::get('upload-201')
                ->withBody(Psr17FactoryDiscovery::findStreamFactory()->createStream('{"documents":[]}'))
        );

        $this->expectException(ServiceException::class);
        $this->expectExceptionMessage('The response does not contain a batch ID.');
        $service->uploadDocument(new CustomsDocument(self::PDF, 'invoice.pdf'));
    }

    /**
     * @return array<string, array{CustomsDocumentInterface}>
     */
    public static function validDocuments(): array
    {
        return [
            'largest file' => [new CustomsDocument(str_pad(self::PDF, 1048576, '%'), 'invoice.pdf')],
            'longest file name' => [new CustomsDocument(self::PDF, str_repeat('a', 56) . '.pdf')],
            'all allowed characters' => [new CustomsDocument(self::PDF, 'Invoice_2026-12 (1).pdf')],
        ];
    }

    #[DataProvider('validDocuments')]
    #[Test]
    public function documentWithinLimitsIsSent(CustomsDocumentInterface $document): void
    {
        $this->createService('upload-201')->uploadDocument($document);

        [$data] = PSR7::convert($this->getLastRequest())->getPartsByName('documents[0].data');
        self::assertSame($document->getFilename(), $data->getFileName());
        self::assertSame(strlen($document->getContent()), strlen($data->getBody()));
    }

    /**
     * @return array<string, array{CustomsDocumentInterface, string}>
     */
    public static function invalidDocuments(): array
    {
        $characters = 'The file name may only contain letters (a-z, A-Z), digits, dot, underscore, hyphen, space '
            . 'and round brackets.';

        return [
            'unsupported type' => [
                new CustomsDocument(self::PDF, 'cn23.pdf', '', 'CN23'),
                'The document type "CN23" is not supported.',
            ],
            'no PDF' => [new CustomsDocument('Hello', 'invoice.pdf'), 'The document is not a PDF file.'],
            'empty file' => [new CustomsDocument('', 'invoice.pdf'), 'The document is not a PDF file.'],
            'file too large' => [
                new CustomsDocument(str_pad(self::PDF, 1048577, '%'), 'invoice.pdf'),
                'The document exceeds the maximum file size of 1 MB.',
            ],
            'file name too long' => [
                new CustomsDocument(self::PDF, str_repeat('a', 57) . '.pdf'),
                'The file name exceeds the maximum length of 60 characters.',
            ],
            'empty file name' => [new CustomsDocument(self::PDF, ''), $characters],
            'umlaut in file name' => [new CustomsDocument(self::PDF, 'Müller.pdf'), $characters],
            'quote in file name' => [new CustomsDocument(self::PDF, 'a"b.pdf'), $characters],
            'path in file name' => [new CustomsDocument(self::PDF, '2026/0001.pdf'), $characters],
            'line break in file name' => [new CustomsDocument(self::PDF, "invoice.pdf\n"), $characters],
        ];
    }

    #[DataProvider('invalidDocuments')]
    #[Test]
    public function invalidDocumentIsNotSent(CustomsDocumentInterface $document, string $message): void
    {
        $service = $this->createService('upload-201');

        try {
            $service->uploadDocument($document);
            self::fail('The invalid document was accepted.');
        } catch (RequestValidatorException $exception) {
            self::assertSame($message, $exception->getMessage());
        }

        self::assertSame([], $this->httpClient->getRequests());
    }

    /**
     * @return array<string, array{string, class-string<ServiceException>, int, string, int|null}>
     */
    public static function errorResponses(): array
    {
        return [
            '400 with reason at top level' => [
                'upload-no-type',
                DetailedServiceException::class,
                400,
                'Error 400: Each document entry must include a document type.',
                null,
            ],
            '400 with validation messages' => [
                'upload-long-name',
                DetailedServiceException::class,
                400,
                "Error 400: Bad Request\n"
                . 'Error (documents[0].dataFileName): File name must be at maximum 60 characters long.',
                null,
            ],
            '401' => [
                'upload-401',
                AuthenticationException::class,
                401,
                'Error 401: The credentials you provided are invalid.',
                null,
            ],
            '413' => [
                'upload-413',
                DetailedServiceException::class,
                413,
                'Error 413: The uploaded file exceeds the maximum allowed size.',
                null,
            ],
            '429' => [
                'synthetic-429',
                DetailedServiceException::class,
                429,
                'Error 429: Rate limit exceeded.',
                12,
            ],
            '429 without JSON' => ['synthetic-429-html', ServiceException::class, 429, 'Too Many Requests', 12],
        ];
    }

    /**
     * @param class-string<ServiceException> $type
     */
    #[DataProvider('errorResponses')]
    #[Test]
    public function errorResponseCausesException(
        string $response,
        string $type,
        int $statusCode,
        string $message,
        ?int $retryAfter
    ): void {
        $service = $this->createService($response);

        try {
            $service->uploadDocument(new CustomsDocument(self::PDF, 'invoice.pdf'));
            self::fail('The error response did not cause an exception.');
        } catch (ServiceException $exception) {
            self::assertSame($type, $exception::class);
            self::assertSame($statusCode, $exception->getCode());
            self::assertSame($message, $exception->getMessage());
            self::assertSame($retryAfter, $exception->getRetryAfter());
        }

        self::assertCount(1, $this->httpClient->getRequests(), 'The SDK must not retry.');
        self::assertTrue($this->logger->hasErrorThatContains($message));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function loggedDocuments(): array
    {
        return [
            'binary PDF' => [self::PDF . 'confidential'],
            'printable PDF' => ["%PDF-1.4\n(confidential) Tj\n%%EOF\n"],
        ];
    }

    #[DataProvider('loggedDocuments')]
    #[Test]
    public function communicationIsLoggedWithoutDocument(string $content): void
    {
        $this->createService('upload-201')->uploadDocument(new CustomsDocument($content, 'invoice.pdf'));

        self::assertTrue($this->logger->hasInfoThatContains('POST /parcel/de/shipping/v2/customs-documents'));
        self::assertTrue($this->logger->hasInfoThatContains('"batchId":"bac435b6-c56b-4fad-8a98-0e76f6f0026b"'));
        self::assertFalse($this->logger->hasInfoThatContains('confidential'));
    }

    #[Test]
    public function bothFactoriesCreateTheService(): void
    {
        self::assertInstanceOf(CustomsDocumentServiceFactoryInterface::class, new ServiceFactory());
        self::assertInstanceOf(CustomsDocumentServiceFactoryInterface::class, new HttpServiceFactory(new Client()));
    }
}
