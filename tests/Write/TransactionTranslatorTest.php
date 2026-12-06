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

    /**
     * Only the named designations flip. A transaction can hold several, and
     * acknowledging one must not acknowledge its siblings.
     */
    public function testAcknowledgeFlipsOnlyTheNamedDesignation(): void
    {
        $read = $this->readTransaction();
        $read['Designations'][] = array_merge($read['Designations'][0], [
            'Id' => 985610299,
            'DesignationNumber' => 84123,
        ]);

        $result = $this->translator()->acknowledge($read, [985610242], 777);

        $this->assertSame('Yes', $result['Designations'][0]['AcknowledgementStatus']);
        $this->assertSame([777], $result['Designations'][0]['AcknowledgementInteractionIds']);
        $this->assertSame('No', $result['Designations'][1]['AcknowledgementStatus']);
        $this->assertSame([], $result['Designations'][1]['AcknowledgementInteractionIds']);
    }

    /**
     * Appended, not replaced: a designation can legitimately be acknowledged by
     * more than one interaction, and the 2023 letter data shows two.
     */
    public function testTheInteractionIdIsAppendedToAnyAlreadyThere(): void
    {
        $read = $this->readTransaction(['AcknowledgementInteractionIds' => [111]]);

        $result = $this->translator()->acknowledge($read, [985610242], 777);

        $this->assertSame([111, 777], $result['Designations'][0]['AcknowledgementInteractionIds']);
    }

    public function testAnInteractionIdAlreadyPresentIsNotDuplicated(): void
    {
        $read = $this->readTransaction(['AcknowledgementInteractionIds' => [777]]);

        $result = $this->translator()->acknowledge($read, [985610242], 777);

        $this->assertSame([777], $result['Designations'][0]['AcknowledgementInteractionIds']);
    }

    public function testAnUnrecognisedEnvelopeFieldIsRefused(): void
    {
        $this->expectException(UntranslatableRecord::class);
        $this->expectExceptionMessageMatches('/SomethingBloomerangAdded/');

        $read = $this->readTransaction();
        $read['SomethingBloomerangAdded'] = 'x';

        $this->translator()->translate($read);
    }

    public function testDesignationsAreDelegatedAndTranslated(): void
    {
        $result = $this->translator()->translate($this->readTransaction());

        $this->assertSame(14337, $result['Designations'][0]['FundId']);
        $this->assertArrayNotHasKey('Fund', $result['Designations'][0]);
        $this->assertSame('No', $result['Designations'][0]['AcknowledgementStatus']);
    }
}
