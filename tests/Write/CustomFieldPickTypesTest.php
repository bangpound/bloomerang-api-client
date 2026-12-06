<?php

namespace Bangpound\Bloomerang\Api\Tests\Write;

use Bangpound\Bloomerang\Api\Client;
use Bangpound\Bloomerang\Api\Write\CustomFieldPickTypes;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class CustomFieldPickTypesTest extends TestCase
{
    /** @param list<array<string, mixed>> $fields */
    private function mockClient(array $fields): MockHttpClient
    {
        return new MockHttpClient(
            array_fill(0, 5, new MockResponse(json_encode(['Results' => $fields], JSON_THROW_ON_ERROR))),
            'https://example.com/v2/'
        );
    }

    /** @param list<array<string, mixed>> $fields */
    private function pickTypes(array $fields): CustomFieldPickTypes
    {
        return new CustomFieldPickTypes(new Client($this->mockClient($fields)));
    }

    public function testItMapsFieldIdToPickType(): void
    {
        $pickTypes = $this->pickTypes([
            ['Id' => 20481, 'Name' => 'Fee Amount', 'DataType' => 'Currency', 'PickType' => 'Freeform'],
            ['Id' => 20483, 'Name' => 'Donation Frequency', 'DataType' => 'Text', 'PickType' => 'PickOne'],
            ['Id' => 17408, 'Name' => 'Multi', 'DataType' => 'Text', 'PickType' => 'PickMultiple'],
        ]);

        $this->assertSame(
            [20481 => 'Freeform', 20483 => 'PickOne', 17408 => 'PickMultiple'],
            $pickTypes->forType('Transaction')
        );
    }

    /**
     * One request per type per run, not one per transaction. A sweep touches
     * thousands of designations and the field list changes about never.
     */
    public function testTheLookupIsMemoised(): void
    {
        $mock = $this->mockClient([
            ['Id' => 20481, 'PickType' => 'Freeform'],
        ]);
        $pickTypes = new CustomFieldPickTypes(new Client($mock));

        $pickTypes->forType('Transaction');
        $pickTypes->forType('Transaction');

        $this->assertSame(1, $mock->getRequestsCount());
    }

    public function testDifferentTypesAreFetchedSeparately(): void
    {
        $mock = $this->mockClient([
            ['Id' => 20481, 'PickType' => 'Freeform'],
        ]);
        $pickTypes = new CustomFieldPickTypes(new Client($mock));

        $pickTypes->forType('Transaction');
        $pickTypes->forType('Constituent');

        $this->assertSame(2, $mock->getRequestsCount());
    }
}
