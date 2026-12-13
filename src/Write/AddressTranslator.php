<?php

namespace Bangpound\Bloomerang\Api\Write;

/**
 * An address, as read, into a PUT address/{id} body.
 *
 * Translate the address as read, then change only the fields that should
 * change, so a PUT carries everything the address already holds. PUT
 * address/{id} keeps the fields a body leaves out (see AddressWriter::update),
 * so a body of only the changed fields works too; this is for when the whole
 * address is in hand and should be sent as it is.
 */
final readonly class AddressTranslator
{
    private const PASS_THROUGH = [
        'AccountId', 'Type', 'Street', 'City', 'State', 'PostalCode', 'Country', 'IsPrimary', 'IsBad',
    ];

    /**
     * Dropped deliberately. Id travels in the path. AuditTrail is assigned by
     * Bloomerang, and a transaction PUT rejects it outright. StateAbbreviation
     * and CountryCode are derived from State and Country and appear only in
     * the read shape.
     */
    private const READ_ONLY = ['Id', 'AuditTrail', 'StateAbbreviation', 'CountryCode'];

    /**
     * @param array<string, mixed> $address
     * @return array<string, mixed>
     */
    public function translate(array $address): array
    {
        $out = [];
        foreach ($address as $key => $value) {
            if (in_array($key, self::READ_ONLY, true)) {
                continue;
            }
            if (in_array($key, self::PASS_THROUGH, true)) {
                $out[$key] = $value;
                continue;
            }

            throw new UntranslatableRecord(sprintf(
                'Address %s carries an unrecognised field "%s". Refusing rather than dropping it. '
                . 'Classify it in AddressTranslator.',
                $address['Id'] ?? '(unknown)',
                $key
            ));
        }

        return $out;
    }
}
