<?php

namespace Bangpound\Bloomerang\Api\Tests\Write;

use Bangpound\Bloomerang\Api\Write\CustomValueTranslator;
use Bangpound\Bloomerang\Api\Write\DesignationTranslator;
use Bangpound\Bloomerang\Api\Write\TransactionTranslator;
use Bangpound\Bloomerang\Api\Write\UntranslatableRecord;
use PHPUnit\Framework\TestCase;

class TransactionTranslatorTest extends TestCase
{
    private function translator(): TransactionTranslator
    {
        return new TransactionTranslator(
            new DesignationTranslator(new CustomValueTranslator([20481 => 'Freeform']))
        );
    }

    /**
     * @param array<string, mixed> $designationOverrides
     * @return array<string, mixed>
     */
    private function readTransaction(array $designationOverrides = []): array
    {
        return [
            'Id' => 985610241,
            'AccountId' => 27989,
            'Date' => '2026-08-08',
            'Amount' => 25.0,
            'Method' => 'CreditCard',
            'NonDeductibleAmount' => 0.0,
            'IsRefunded' => 'No',
            'RefundIds' => [],
            'AttachmentIds' => [],
            'IntegrationUrl' => '',
            'CheckNumber' => '',
            'TransactionNumber' => 83811,
            'AuditTrail' => ['CreatedDate' => '2026-08-09T03:27:54Z'],
            'Designations' => [array_merge([
                'Id' => 985610242,
                'TransactionId' => 985610241,
                'Fund' => ['Id' => 14337, 'Name' => 'General Support'],
                'Type' => 'Donation',
                'Amount' => 25.0,
                'AcknowledgementStatus' => 'No',
                'AcknowledgementInteractionIds' => [],
                'DesignationNumber' => 84122,
                'SoftCreditIds' => [],
                'AttachmentIds' => [],
                'CustomValues' => [],
                'AuditTrail' => [],
            ], $designationOverrides)],
        ];
    }

    public function testTheEnvelopeKeepsOnlyWritableFields(): void
    {
        $result = $this->translator()->translate($this->readTransaction());

        $this->assertSame(27989, $result['AccountId']);
        $this->assertSame('2026-08-08', $result['Date']);
        $this->assertSame('CreditCard', $result['Method']);
        foreach (['Id', 'TransactionNumber', 'AuditTrail', 'IsRefunded', 'RefundIds'] as $key) {
            $this->assertArrayNotHasKey($key, $result, "$key must not be sent");
        }
    }

    public function testAnUnrecognisedEnvelopeFieldIsRefused(): void
    {
        $this->expectException(UntranslatableRecord::class);
        $this->expectExceptionMessageMatches('/SomethingBloomerangAdded/');

        $read = $this->readTransaction();
        $read['SomethingBloomerangAdded'] = 'x';

        $this->translator()->translate($read);
    }

    /**
     * The contract callers rely on to modify one designation before a PUT:
     * $body['Designations'][$i] is the translation of $read['Designations'][$i].
     * Designations have no id that survives a write, so position is the only
     * way to say which one to change.
     */
    public function testTranslatedDesignationsKeepTheirReadPositions(): void
    {
        $read = $this->readTransaction();
        $first = $read['Designations'][0];
        $read['Designations'] = [
            $first,
            array_merge($first, ['Id' => 985610243, 'Fund' => ['Id' => 20000, 'Name' => 'Other'], 'Amount' => 5.0]),
            array_merge($first, ['Id' => 985610244, 'Fund' => ['Id' => 30000, 'Name' => 'Third'], 'Amount' => 7.0]),
        ];

        $result = $this->translator()->translate($read);

        $this->assertSame([0, 1, 2], array_keys($result['Designations']));
        $this->assertSame([14337, 20000, 30000], array_column($result['Designations'], 'FundId'));
        $this->assertSame([25.0, 5.0, 7.0], array_column($result['Designations'], 'Amount'));
    }

    public function testDesignationsAreDelegatedAndTranslated(): void
    {
        $result = $this->translator()->translate($this->readTransaction());

        $this->assertSame(14337, $result['Designations'][0]['FundId']);
        $this->assertArrayNotHasKey('Fund', $result['Designations'][0]);
        $this->assertSame('No', $result['Designations'][0]['AcknowledgementStatus']);
    }
}
