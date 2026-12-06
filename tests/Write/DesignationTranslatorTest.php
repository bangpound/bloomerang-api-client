<?php

namespace Bangpound\Bloomerang\Api\Tests\Write;

use Bangpound\Bloomerang\Api\Write\CustomValueTranslator;
use Bangpound\Bloomerang\Api\Write\DesignationTranslator;
use Bangpound\Bloomerang\Api\Write\UntranslatableRecord;
use PHPUnit\Framework\TestCase;

class DesignationTranslatorTest extends TestCase
{
    private function translator(): DesignationTranslator
    {
        return new DesignationTranslator(new CustomValueTranslator([
            20481 => 'Freeform',
            20483 => 'PickOne',
        ]));
    }

    /**
     * Structurally faithful to a real read, with invented values. Mirrors the
     * CLI's fixture discipline: never copy donor data.
     */
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function readDesignation(array $overrides = []): array
    {
        return array_merge([
            'Id' => 985610242,
            'TransactionId' => 985610241,
            'Fund' => ['Id' => 14337, 'Name' => 'General Support'],
            'Campaign' => ['Id' => 268288, 'Name' => 'DonateNow'],
            'SoftCreditIds' => [],
            'AttachmentIds' => [],
            'Type' => 'Donation',
            'Amount' => 25.0,
            'NonDeductibleAmount' => 0.0,
            'AcknowledgementStatus' => 'No',
            'AcknowledgementInteractionIds' => [],
            'DesignationNumber' => 84122,
            'CustomValues' => [
                ['FieldId' => 20481, 'FieldText' => 'Fee Amount', 'Value' => ['Id' => 1, 'Value' => '$0.75']],
                ['FieldId' => 20483, 'FieldText' => 'Frequency', 'Value' => ['Id' => 21505, 'Value' => 'Monthly']],
            ],
            'AuditTrail' => ['CreatedDate' => '2026-08-09T03:27:54Z'],
        ], $overrides);
    }

    public function testFundAndCampaignBecomeIds(): void
    {
        $result = $this->translator()->translate($this->readDesignation());

        $this->assertSame(14337, $result['FundId']);
        $this->assertSame(268288, $result['CampaignId']);
        $this->assertArrayNotHasKey('Fund', $result);
        $this->assertArrayNotHasKey('Campaign', $result);
    }

    /**
     * THE test. 609 of 1002 sampled designations carry a RecurringDonationId,
     * and a PUT replaces the designation -- so dropping this field severs three
     * donations in five from their recurring schedule.
     */
    public function testRecurringDonationIdSurvives(): void
    {
        $result = $this->translator()->translate($this->readDesignation([
            'RecurringDonationId' => 555111,
        ]));

        $this->assertSame(555111, $result['RecurringDonationId']);
    }

    public function testTheRecurringScheduleFieldsSurvive(): void
    {
        $result = $this->translator()->translate($this->readDesignation([
            'RecurringDonationFrequency' => 'Monthly',
            'RecurringDonationStartDate' => '2025-01-01',
            'RecurringDonationEndDate' => '2027-01-01',
            'RecurringDonationDay1' => 1,
            'RecurringDonationDay2' => 15,
        ]));

        $this->assertSame('Monthly', $result['RecurringDonationFrequency']);
        $this->assertSame('2025-01-01', $result['RecurringDonationStartDate']);
        $this->assertSame('2027-01-01', $result['RecurringDonationEndDate']);
        $this->assertSame(1, $result['RecurringDonationDay1']);
        $this->assertSame(15, $result['RecurringDonationDay2']);
    }

    public function testPledgeTributeAppealAndQuickbooksSurvive(): void
    {
        $result = $this->translator()->translate($this->readDesignation([
            'PledgeId' => 11,
            'TributeId' => 22,
            'Appeal' => ['Id' => 33, 'Name' => 'Spring'],
            'QuickbooksAccount' => ['Id' => 44, 'Name' => 'Income'],
        ]));

        $this->assertSame(11, $result['PledgeId']);
        $this->assertSame(22, $result['TributeId']);
        $this->assertSame(33, $result['AppealId']);
        $this->assertSame(44, $result['QuickbooksAccountId']);
    }

    /**
     * Read-only and derived. AuditTrail in particular is rejected outright:
     * "Property 'model.AuditTrail': No parameterless constructor defined".
     */
    public function testReadOnlyFieldsAreStripped(): void
    {
        $result = $this->translator()->translate($this->readDesignation());

        foreach (['Id', 'TransactionId', 'DesignationNumber', 'AuditTrail', 'SoftCreditIds', 'AttachmentIds'] as $key) {
            $this->assertArrayNotHasKey($key, $result, "$key must not be sent");
        }
    }

    public function testCustomValuesAreTranslated(): void
    {
        $result = $this->translator()->translate($this->readDesignation());

        $this->assertSame([
            ['FieldId' => 20481, 'Value' => '$0.75'],
            ['FieldId' => 20483, 'ValueId' => 21505],
        ], $result['CustomValues']);
    }

    /**
     * Soft credits are 0.2% of real designations and the write model expects
     * SoftCredits objects while the read gives SoftCreditIds. Rather than
     * fabricate them, refuse the designation so the caller quarantines it.
     */
    public function testADesignationWithSoftCreditsIsRefused(): void
    {
        $this->expectException(UntranslatableRecord::class);
        $this->expectExceptionMessageMatches('/soft credit/i');

        $this->translator()->translate($this->readDesignation([
            'SoftCreditIds' => [900, 901],
        ]));
    }

    public function testADesignationWithAttachmentsIsRefused(): void
    {
        $this->expectException(UntranslatableRecord::class);
        $this->expectExceptionMessageMatches('/attachment/i');

        $this->translator()->translate($this->readDesignation([
            'AttachmentIds' => [700],
        ]));
    }

    /**
     * A Fund/Campaign/Appeal/QuickbooksAccount present without a usable Id
     * must not be silently dropped -- that would strip it from the record on
     * a write, since a PUT replaces the whole designation.
     */
    public function testAFundPresentWithoutAnIdIsRefused(): void
    {
        $this->expectException(UntranslatableRecord::class);
        $this->expectExceptionMessageMatches('/Fund/');

        $this->translator()->translate($this->readDesignation([
            'Fund' => ['Name' => 'General Support'],
        ]));
    }

    /**
     * Absence is the normal representation of "no campaign" -- only 308 of
     * 1,002 sampled designations carry a Campaign key at all -- so an absent
     * key must stay silent rather than being refused.
     */
    public function testAnAbsentCampaignIsNotRefused(): void
    {
        $designation = $this->readDesignation();
        unset($designation['Campaign']);

        $result = $this->translator()->translate($designation);

        $this->assertArrayNotHasKey('CampaignId', $result);
    }

    /**
     * A field the read carries and the write model has no place for must not be
     * dropped silently. If Bloomerang adds one, the sweep should stop rather
     * than quietly discard it on every write.
     */
    public function testAnUnrecognisedReadFieldIsRefused(): void
    {
        $this->expectException(UntranslatableRecord::class);
        $this->expectExceptionMessageMatches('/SomethingBloomerangAdded/');

        $this->translator()->translate($this->readDesignation([
            'SomethingBloomerangAdded' => 'x',
        ]));
    }
}
