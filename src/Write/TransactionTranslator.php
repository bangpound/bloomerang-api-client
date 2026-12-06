<?php

namespace Bangpound\Bloomerang\Api\Write;

/**
 * A transaction, as read, into a PUT body.
 *
 * To change a designation (for example to acknowledge it), translate the whole
 * transaction and then edit $body['Designations'][$i], where $i is that
 * designation's position in $read['Designations']. Positions are preserved, and
 * position is the only stable handle: a PUT replaces designations, so their Id
 * and DesignationNumber change on every write.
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
}
