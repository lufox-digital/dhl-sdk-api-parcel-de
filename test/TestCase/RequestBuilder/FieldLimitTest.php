<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Test\TestCase\RequestBuilder;

use Dhl\Sdk\ParcelDe\Shipping\Api\ShipmentOrderRequestBuilderInterface as Builder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The field limits published on the request builder interface must match the API schema the SDK
 * validates against, so a schema update cannot silently leave them behind.
 */
class FieldLimitTest extends TestCase
{
    /**
     * Constants named like this are field limits and must be covered by the limit provider.
     */
    private const LIMIT_NAME_PATTERN = '/_(MAX_LENGTH|MIN_LENGTH|LENGTH|MAX_COUNT|MAX_VALUE|PATTERN)$/';

    /**
     * The bundled schema, found by its file name so that a re-bundled API version is picked up.
     *
     * @return array<string, mixed>
     */
    private function schemas(): array
    {
        $files = glob(__DIR__ . '/../../../src/Http/ClientPlugin/parcel-de-shipping-v*.yaml') ?: [];
        self::assertCount(1, $files, 'exactly one bundled API schema');

        return Yaml::parseFile($files[0])['components']['schemas'];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function limitProvider(): array
    {
        return [
            'name' => ['NAME_MAX_LENGTH', 'ContactAddress.name1', 'maxLength'],
            'company' => ['NAME_MAX_LENGTH', 'ContactAddress.name2', 'maxLength'],
            'street name' => ['STREET_NAME_MAX_LENGTH', 'ContactAddress.addressStreet', 'maxLength'],
            'street number' => ['STREET_NUMBER_MAX_LENGTH', 'ContactAddress.addressHouse', 'maxLength'],
            'address addition' => ['ADDRESS_ADDITION_MAX_LENGTH', 'ContactAddress.additionalAddressInformation1', 'maxLength'],
            'city' => ['CITY_MAX_LENGTH', 'ContactAddress.city', 'maxLength'],
            'postal code min' => ['POSTAL_CODE_MIN_LENGTH', 'ContactAddress.postalCode', 'minLength'],
            'postal code max' => ['POSTAL_CODE_MAX_LENGTH', 'ContactAddress.postalCode', 'maxLength'],
            'postal code pattern' => ['POSTAL_CODE_PATTERN', 'ContactAddress.postalCode', 'pattern'],
            'email' => ['EMAIL_MAX_LENGTH', 'ContactAddress.email', 'maxLength'],
            'state' => ['STATE_MAX_LENGTH', 'ContactAddress.state', 'maxLength'],
            'phone' => ['PHONE_MAX_LENGTH', 'ContactAddress.phone', 'maxLength'],
            'shipper name' => ['NAME_MAX_LENGTH', 'Shipper.name1', 'maxLength'],
            'shipper street name' => ['STREET_NAME_MAX_LENGTH', 'Shipper.addressStreet', 'maxLength'],
            'shipper street number' => ['STREET_NUMBER_MAX_LENGTH', 'Shipper.addressHouse', 'maxLength'],
            'shipper city' => ['CITY_MAX_LENGTH', 'Shipper.city', 'maxLength'],
            'shipper postal code min' => ['POSTAL_CODE_MIN_LENGTH', 'Shipper.postalCode', 'minLength'],
            'shipper postal code max' => ['POSTAL_CODE_MAX_LENGTH', 'Shipper.postalCode', 'maxLength'],
            'shipper postal code pattern' => ['POSTAL_CODE_PATTERN', 'Shipper.postalCode', 'pattern'],
            'shipper email' => ['EMAIL_MAX_LENGTH', 'Shipper.email', 'maxLength'],
            'locker name' => ['NAME_MAX_LENGTH', 'Locker.name', 'maxLength'],
            'post office name' => ['NAME_MAX_LENGTH', 'PostOffice.name', 'maxLength'],
            'post office email' => ['EMAIL_MAX_LENGTH', 'PostOffice.email', 'maxLength'],
            'shipment reference min' => ['SHIPMENT_REFERENCE_MIN_LENGTH', 'Shipment.refNo', 'minLength'],
            'shipment reference max' => ['SHIPMENT_REFERENCE_MAX_LENGTH', 'Shipment.refNo', 'maxLength'],
            'transfer note 1' => ['TRANSFER_NOTE_MAX_LENGTH', 'VASCashOnDelivery.transferNote1', 'maxLength'],
            'transfer note 2' => ['TRANSFER_NOTE_MAX_LENGTH', 'VASCashOnDelivery.transferNote2', 'maxLength'],
            'amount (cash on delivery, insurance, item value)' => ['AMOUNT_MAX_VALUE', 'Value.value', 'maximum'],
            'export type description' => ['EXPORT_TYPE_DESCRIPTION_MAX_LENGTH', 'CustomsDetails.exportDescription', 'maxLength'],
            'place of committal' => ['PLACE_OF_COMMITTAL_MAX_LENGTH', 'CustomsDetails.officeOfOrigin', 'maxLength'],
            'permit number' => ['PERMIT_NUMBER_MAX_LENGTH', 'CustomsDetails.permitNo', 'maxLength'],
            'attestation number' => ['ATTESTATION_NUMBER_MAX_LENGTH', 'CustomsDetails.attestationNo', 'maxLength'],
            'sender customs reference' => ['CUSTOMS_REFERENCE_MAX_LENGTH', 'CustomsDetails.shipperCustomsRef', 'maxLength'],
            'addressee customs reference' => ['CUSTOMS_REFERENCE_MAX_LENGTH', 'CustomsDetails.consigneeCustomsRef', 'maxLength'],
            'master reference number' => ['MASTER_REFERENCE_NUMBER_MAX_LENGTH', 'CustomsDetails.MRN', 'maxLength'],
            'export items' => ['EXPORT_ITEMS_MAX_COUNT', 'CustomsDetails.items', 'maxItems'],
            'export item description' => ['EXPORT_ITEM_DESCRIPTION_MAX_LENGTH', 'Commodity.itemDescription', 'maxLength'],
        ];
    }

    #[DataProvider('limitProvider')]
    public function testLimitMatchesSchema(string $constant, string $field, string $keyword): void
    {
        [$schema, $property] = explode('.', $field);
        $expected = $this->schemas()[$schema]['properties'][$property][$keyword];

        self::assertSame($expected, constant(Builder::class . '::' . $constant));
    }

    public function testBillingNumberLengthMatchesSchemaPattern(): void
    {
        self::assertSame('\w{10}\d{2}\w{2}', $this->schemas()['Shipment']['properties']['billingNumber']['pattern']);
        self::assertSame(10 + 2 + 2, Builder::BILLING_NUMBER_LENGTH);
    }

    public function testEveryLimitConstantIsComparedWithTheSchema(): void
    {
        $limits = array_filter(
            array_keys((new \ReflectionClass(Builder::class))->getConstants()),
            static fn (string $name): bool => (bool) preg_match(self::LIMIT_NAME_PATTERN, $name)
        );
        $covered = array_column(self::limitProvider(), 0);
        $covered[] = 'BILLING_NUMBER_LENGTH';

        self::assertSame([], array_values(array_diff($limits, $covered)), 'limit constants without a schema row');
    }
}
