<?php

namespace Bangpound\Bloomerang\Api\Write;

/**
 * A transaction, as read, into a PUT body -- and the one mutation this project
 * needs to make to it.
 */
final readonly class TransactionTranslator
{
    private const PASS_THROUGH = [
        'AccountId', 'Date', 'Amount', 'Method', 'CheckNumber', 'CheckDate', 'IntegrationUrl',
        'CreditCardType', 'CreditCardLastFourDigits', 'CreditCardExpMonth', 'CreditCardExpYear',
        'EftAccountType', 'EftLastFourDigits', 'EftRoutingNumber', 'FeeAmount',
        'InKindDescription', 'InKindMarketValue', 'InKindType', 'WalletItemId',
    ];

    /**
     * Dropped deliberately. Id travels in the path; the rest are assigned or
     * derived by Bloomerang, and AuditTrail is rejected outright ("No
     * parameterless constructor defined for this object").
     */
    private const READ_ONLY = [
        'Id', 'TransactionNumber', 'AuditTrail', 'IsRefunded', 'RefundIds',
        'AttachmentIds', 'NonDeductibleAmount',
    ];

    public function __construct(private DesignationTranslator $designations)
    {
    }

    /**
     * @param array<string, mixed> $transaction
     * @return array<string, mixed>
     */
    public function translate(array $transaction): array
    {
        $out = [];
        foreach ($transaction as $key => $value) {
            if (in_array($key, self::READ_ONLY, true)) {
                continue;
            }
            if ($key === 'Designations') {
                foreach ($value as $designation) {
                    $out['Designations'][] = $this->designations->translate($designation);
                }
                continue;
            }
            if (in_array($key, self::PASS_THROUGH, true)) {
                $out[$key] = $value;
                continue;
            }

            throw new UntranslatableRecord(sprintf(
                'Transaction %s carries an unrecognised field "%s". Refusing rather than dropping it. '
                . 'Classify it in TransactionTranslator.',
                $transaction['Id'] ?? '(unknown)',
                $key
            ));
        }

        return $out;
    }

    /**
     * The write body that acknowledges the named designations against one
     * interaction, leaving every other designation on the transaction alone.
     *
     * @param array<string, mixed> $transaction
     * @param list<int> $designationIds
     * @return array<string, mixed>
     */
    public function acknowledge(array $transaction, array $designationIds, int $interactionId): array
    {
        $body = $this->translate($transaction);

        foreach ($transaction['Designations'] as $i => $designation) {
            if (!in_array((int) ($designation['Id'] ?? 0), $designationIds, true)) {
                continue;
            }

            $existing = $body['Designations'][$i]['AcknowledgementInteractionIds'] ?? [];
            $body['Designations'][$i]['AcknowledgementStatus'] = 'Yes';
            $body['Designations'][$i]['AcknowledgementInteractionIds'] = in_array($interactionId, $existing, true)
                ? $existing
                : [...$existing, $interactionId];
        }

        return $body;
    }
}
