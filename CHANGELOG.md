# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Unreleased

### Changed

- Require `netresearch/jsonmapper` 6.x.
- Require `league/openapi-psr7-validator` 0.24.
- Name Lufox Digital GmbH as author and copyright holder.

### Removed

- PHP 8.1 and 8.2 are no longer supported. The minimum PHP version is 8.3.

## 1.7.0

### Added

- Service to upload customs documents (commercial or proforma invoice) for paperless customs clearance, see
  `CustomsDocumentServiceInterface` and `CustomsDocumentServiceFactoryInterface`
- Service `paperlessCustoms` for shipment orders, see `PaperlessCustomsRequestBuilderInterface::setPaperlessCustoms()`
- `ServiceException::getRetryAfter()` with the delay in seconds demanded by the API, e.g. if the rate limit is
  exceeded (exception code 429); the SDK does not wait or retry
- Constants on `ShipmentOrderRequestBuilderInterface` with the limits of the API schema (field lengths, the
  maximum of every amount, the postal code format, the number of customs items), for checking values before
  a request is sent; outside the sandbox the SDK does not validate requests against the schema
- `ShipmentOrderServiceInterface::createShipmentOrders()`, implemented by the shipment service, returns one
  `ShipmentOrderResultInterface` per shipment order, including DHL's reason for rejected ones; unlike
  `createShipments()`, a batch in which all shipment orders are rejected does not throw

### Changed

- Updated DHL API schema to v2.2.0
- The messages of `validateShipments()` no longer contain empty parentheses for validation messages without a
  property: `Error: …` instead of `Error (): …`
- Exception messages contain the reason given by the API for errors reported without shipment items, e.g. invalid
  credentials, and for error responses with content type `application/problem+json`
- PDF files are never logged, even if they consist of printable characters only

### Fixed

- The HTTP status is available as exception code if an error response announces JSON but has no valid JSON body
- Cash on delivery transfer notes are shortened to the API limit of two notes with 35 characters each, counted
  in characters: text that does not fit is wrapped between words, split within words if that is not enough, and
  cut after the second note; invalid UTF-8 is replaced

## 1.6.1

### Fixed

- `setIdentCheck()` now transmits the last name as `services.identCheck.lastName` and the first name as
  `services.identCheck.firstName`; previously both values were swapped (DHLGW-1611). Callers that swapped
  the arguments to work around this must pass them in the documented order `($lastName, $firstName)`

## 1.6.0

### Added

- Constant `ShipmentServiceInterface::MAX_SHIPMENTS_PER_REQUEST` with the maximum number of shipments
  the API accepts in one call to create or cancel shipments, for splitting larger batches into multiple calls

### Deprecated

- `ShipmentOrderRequestBuilderInterface::setRequestIndex()`, as the value is not used; response request indices
  are the position of the shipment in the request. It will be removed in a future major release

## 1.5.0

### Fixed

- GoGreen Plus for the enclosed return shipment label is now transmitted as `services.dhlRetoure.goGreenPlus`
  as required by the API specification, instead of the unknown top-level property `services.returnShipmentGoGreenPlus`
  which the API silently ignored

### Changed

- Updated DHL API schema to v2.1.14

## 1.4.0

### Added

- Currency parameter for customs details, applied to postal charges and export item values (default: EUR)

## 1.3.0

### Added

- GoGreen Plus service support for climate-neutral shipping
- GoGreen Plus service support for return shipments

## 1.2.0

### Added

- PHP 8.4 compatibility

### Changed

- Updated DHL API schema to v2.1.12
- Updated JsonMapper to 5.x
- Updated PHPStan to 2.x
- Updated Rector to 2.x

### Removed

- PSR Log v1 support

## 1.1.0

- Add support for MRN (Master Reference Number)

## 1.0.0

- Initial release
