<?php

namespace Bangpound\Bloomerang\Api\Write;

/**
 * A designation, as read, into the body a PUT accepts.
 *
 * WHY COMPLETENESS IS NOT OPTIONAL. There is no designation-level write, so
 * acknowledging means PUTting the whole transaction -- and a PUT REPLACES
 * designations rather than updating them (measured: Id and DesignationNumber
 * both change). Every field this class fails to carry is destroyed on every
 * acknowledgement. Measured over 1,002 real designations, 609 (60.8%) carry a
 * RecurringDonationId, so a translator that omits it severs three donations in
 * five from their recurring schedule.
 *
 * The design is therefore deliberately closed: every read key is either
 * carried, explicitly known to be read-only, or REFUSED. A key nobody has
 * classified stops the run rather than being dropped.
 */
final readonly class DesignationTranslator
{
    /** Read keys that map to a write key of the same name. */
    private const PASS_THROUGH = [
        'Type', 'Amount', 'Note', 'NonDeductibleAmount', 'AcknowledgementStatus',
        'AcknowledgementInteractionIds', 'IsExtraPayment', 'PledgeId', 'PledgeFrequency',
        'PledgeInstallments', 'TributeId', 'RecurringDonationId', 'RecurringDonationFrequency',
        'RecurringDonationStartDate', 'RecurringDonationEndDate', 'RecurringDonationDay1',
        'RecurringDonationDay2',
    ];

    /** Read key => write key, where the read gives an object and the write wants its id. */
    private const OBJECT_TO_ID = [
        'Fund' => 'FundId',
        'Campaign' => 'CampaignId',
        'Appeal' => 'AppealId',
        'QuickbooksAccount' => 'QuickbooksAccountId',
    ];

    /**
     * Read-only or derived. Bloomerang recomputes these; sending them is either
     * rejected (AuditTrail) or meaningless.
     */
    private const READ_ONLY = [
        'Id', 'TransactionId', 'DesignationNumber', 'AuditTrail', 'LastPaymentStatus',
        'RecurringDonationStatus', 'RecurringDonationNextInstallmentDate',
        'RecurringDonationPaymentIds',
    ];

    /**
     * Present on the read as ids, but the write model wants full objects we
     * cannot reconstruct from ids alone. Rare (soft credits 0.2%, attachments
     * 0% of real designations), so refusing is cheaper than fabricating.
     */
    private const REFUSE_IF_POPULATED = [
        'SoftCreditIds' => 'soft credits',
        'AttachmentIds' => 'attachments',
    ];

    public function __construct(private CustomValueTranslator $customValues)
    {
    }

    /**
     * @param array<string, mixed> $designation
     * @return array<string, mixed>
     */
    public function translate(array $designation): array
    {
        $out = [];

        foreach ($designation as $key => $value) {
            if (in_array($key, self::READ_ONLY, true)) {
                continue;
            }

            if (isset(self::REFUSE_IF_POPULATED[$key])) {
                if (!empty($value)) {
                    throw new UntranslatableRecord(sprintf(
                        'Designation %s carries %s, which cannot be reproduced in a write body from ids alone. '
                        . 'A PUT replaces the designation, so writing it would destroy them.',
                        $designation['Id'] ?? '(unknown)',
                        self::REFUSE_IF_POPULATED[$key]
                    ));
                }
                continue;
            }

            if (isset(self::OBJECT_TO_ID[$key])) {
                if (!isset($value['Id'])) {
                    throw new UntranslatableRecord(sprintf(
                        'Designation %s carries a "%s" without a usable Id. Refusing rather than dropping it: '
                        . 'a PUT replaces the designation, so writing it without %s would silently strip it.',
                        $designation['Id'] ?? '(unknown)',
                        $key,
                        $key
                    ));
                }
                $out[self::OBJECT_TO_ID[$key]] = (int) $value['Id'];
                continue;
            }

            if ($key === 'CustomValues') {
                $translated = [];
                foreach ($value as $customValue) {
                    $one = $this->customValues->translate($customValue);
                    if ($one !== []) {
                        $translated[] = $one;
                    }
                }
                if ($translated !== []) {
                    $out['CustomValues'] = $translated;
                }
                continue;
            }

            if (in_array($key, self::PASS_THROUGH, true)) {
                $out[$key] = $value;
                continue;
            }

            throw new UntranslatableRecord(sprintf(
                'Designation %s carries an unrecognised field "%s". Refusing rather than dropping it: '
                . 'a PUT replaces the designation, so an unclassified field would be destroyed on every write. '
                . 'Classify it in DesignationTranslator.',
                $designation['Id'] ?? '(unknown)',
                $key
            ));
        }

        return $out;
    }
}
