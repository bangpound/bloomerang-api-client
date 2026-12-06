<?php

namespace Bangpound\Bloomerang\Api\Tests\Write;

use Bangpound\Bloomerang\Api\Write\AddressTranslator;
use Bangpound\Bloomerang\Api\Write\UntranslatableRecord;
use PHPUnit\Framework\TestCase;

class AddressTranslatorTest extends TestCase
{
    /** An address in the shape GET addresses and GET address/{id} return. */
    private const READ = [
        'Id' => 7001,
        'AccountId' => 27989,
        'Type' => 'Home',
        'Street' => '12 Sample Row',
        'City' => 'Springfield',
        'State' => 'Illinois',
        'PostalCode' => '62701',
        'Country' => 'United States',
        'IsPrimary' => true,
        'IsBad' => false,
        'AuditTrail' => [
            'CreatedDate' => '2024-01-02T03:04:05Z',
            'CreatedName' => 'Sample User',
            'LastModifiedDate' => '2024-01-02T03:04:05Z',
            'LastModifiedName' => 'Sample User',
        ],
        'StateAbbreviation' => 'IL',
        'CountryCode' => 'US',
    ];

    public function testEveryWritableFieldIsCarriedOver(): void
    {
        $this->assertSame([
            'AccountId' => 27989,
            'Type' => 'Home',
            'Street' => '12 Sample Row',
            'City' => 'Springfield',
            'State' => 'Illinois',
            'PostalCode' => '62701',
            'Country' => 'United States',
            'IsPrimary' => true,
            'IsBad' => false,
        ], (new AddressTranslator())->translate(self::READ));
    }

    /**
     * Id travels in the path. AuditTrail, StateAbbreviation and CountryCode are
     * in the read shape only; the write shape has no place for them.
     */
    public function testReadOnlyFieldsAreLeftOut(): void
    {
        $body = (new AddressTranslator())->translate(self::READ);

        foreach (['Id', 'AuditTrail', 'StateAbbreviation', 'CountryCode'] as $key) {
            $this->assertArrayNotHasKey($key, $body);
        }
    }

    public function testAnUnrecognisedFieldIsRefusedAndNamed(): void
    {
        $this->expectException(UntranslatableRecord::class);
        $this->expectExceptionMessageMatches('/Address 7001 .*"Latitude"/');

        (new AddressTranslator())->translate(self::READ + ['Latitude' => 39.8]);
    }
}
