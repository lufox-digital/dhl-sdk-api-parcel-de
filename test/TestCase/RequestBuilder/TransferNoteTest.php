<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace Dhl\Sdk\ParcelDe\Shipping\Test\TestCase\RequestBuilder;

use Dhl\Sdk\ParcelDe\Shipping\Api\ShipmentOrderRequestBuilderInterface;
use Dhl\Sdk\ParcelDe\Shipping\RequestBuilder\ShipmentOrderRequestBuilder;
use Dhl\Sdk\ParcelDe\Shipping\Test\Provider\RequestData\DomesticWithServices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Cash on delivery transfer notes must match the API schema (VASCashOnDelivery): transferNote1 is
 * required, transferNote2 is optional, both of at most 35 characters, as valid UTF-8. The builder fits
 * any given notes into that shape, counting characters instead of bytes, so multibyte characters are
 * never cut in half.
 */
class TransferNoteTest extends TestCase
{
    /**
     * Build a COD shipment order with the given notes and read the transfer notes from its payload.
     *
     * @param array<string|null> $notes
     * @return array{0: string|null, 1: string|null} transferNote1 and transferNote2, null if not sent
     */
    private function transferNotes(array $notes): array
    {
        $requestData = new class ($notes) extends DomesticWithServices {
            /**
             * @param array<string|null> $notes
             */
            public function __construct(private readonly array $notes)
            {
            }

            protected function setBuilderData(ShipmentOrderRequestBuilderInterface $builder, array $data): void
            {
                parent::setBuilderData($builder, $data);
                $builder->setShipperBankData(
                    $data['shipperBankOwner'],
                    $data['shipperBankName'],
                    $data['shipperBankIban'],
                    $data['shipperBankBic'],
                    $data['shipperBankReference'],
                    $this->notes
                );
            }
        };

        $shipmentOrder = $requestData->createShipmentOrder(new ShipmentOrderRequestBuilder());
        $payload = json_decode(json_encode($shipmentOrder, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $cod = $payload['services']['cashOnDelivery'];

        // the SDK serializer drops empty values, an absent note is reported as null
        return [$cod['transferNote1'] ?? null, $cod['transferNote2'] ?? null];
    }

    /**
     * @param array{0: string|null, 1: string|null} $notes
     */
    private function assertNotesFitTheSchema(array $notes): void
    {
        self::assertNotNull($notes[0], 'transferNote1 is required');
        foreach (array_filter($notes, is_string(...)) as $note) {
            self::assertTrue(mb_check_encoding($note, 'UTF-8'), 'transfer note is not valid UTF-8');
            self::assertLessThanOrEqual(
                ShipmentOrderRequestBuilderInterface::TRANSFER_NOTE_MAX_LENGTH,
                mb_strlen($note, 'UTF-8'),
                'transfer note exceeds the schema limit'
            );
        }
    }

    /**
     * @param array<string|null> $notes
     * @param array{0: string|null, 1: string|null} $expected
     */
    #[DataProvider('notesProvider')]
    public function testNotesFitTheSchema(array $notes, array $expected): void
    {
        $transferNotes = $this->transferNotes($notes);

        self::assertSame($expected, $transferNotes);
        $this->assertNotesFitTheSchema($transferNotes);
    }

    /**
     * @return array<string, array{0: array<string|null>, 1: array{0: string|null, 1: string|null}}>
     */
    public static function notesProvider(): array
    {
        $a35 = str_repeat('A', 35);
        $b35 = str_repeat('B', 35);
        $umlauts35 = str_repeat('ü', 35);

        return [
            'compliant notes are passed unchanged' => [
                ['Bank Note 1', 'Bank Note 2'],
                ['Bank Note 1', 'Bank Note 2'],
            ],
            'single short note' => [['Max Mustermann #100000001', ''], ['Max Mustermann #100000001', null]],
            'empty first note, the second becomes transferNote1' => [['', 'X'], ['X', null]],
            'null first note, the second becomes transferNote1' => [[null, 'X'], ['X', null]],
            'note of exactly 35 characters is passed unchanged' => [[$umlauts35, ''], [$umlauts35, null]],
            'word of 36 characters is split by characters' => [[$umlauts35 . 'ä', ''], [$umlauts35, 'ä']],
            'long note is wrapped between words' => [
                ['Bestellung 100000001 von Jürgen Müller-Lüdenscheidt', ''],
                ['Bestellung 100000001 von Jürgen', 'Müller-Lüdenscheidt'],
            ],
            'too long second note is fitted as well' => [
                ['Bestellung 100000001', 'Jürgen Müller-Lüdenscheidt aus Düsseldorf'],
                ['Bestellung 100000001 Jürgen', 'Müller-Lüdenscheidt aus Düsseldorf'],
            ],
            'text that does not wrap into two notes is split by characters' => [
                ['Order 000000123 https://example.com/pay/abcdefghijklmnop', ''],
                ['Order 000000123 https://example.com', '/pay/abcdefghijklmnop'],
            ],
            'split by characters counts characters, not bytes' => [
                ['Jürgen Müller-Lüdenscheidt Größenwahnstraße Düsseldorf Bestellung 150', ''],
                ['Jürgen Müller-Lüdenscheidt Größenwa', 'hnstraße Düsseldorf Bestellung 150'],
            ],
            'text beyond 70 characters is cut' => [[$a35 . $b35 . 'C', ''], [$a35, $b35]],
            'a third note after two full notes is cut' => [[$a35, $b35, 'C'], [$a35, $b35]],
            'invalid UTF-8 is replaced, not dropped' => [["M\xFCller #1", ''], ['M?ller #1', null]],
        ];
    }

    /**
     * The notes are UTF-8 regardless of the mbstring default encoding the calling application configured.
     */
    public function testNotesAreSplitAsUtf8WithAnotherInternalEncoding(): void
    {
        $internalEncoding = mb_internal_encoding();
        mb_internal_encoding('ISO-8859-1');

        try {
            $transferNotes = $this->transferNotes(
                ['Jürgen Müller-Lüdenscheidt Größenwahnstraße Düsseldorf Bestellung 150']
            );
        } finally {
            mb_internal_encoding($internalEncoding);
        }

        self::assertSame(
            ['Jürgen Müller-Lüdenscheidt Größenwa', 'hnstraße Düsseldorf Bestellung 150'],
            $transferNotes
        );
        $this->assertNotesFitTheSchema($transferNotes);
    }
}
