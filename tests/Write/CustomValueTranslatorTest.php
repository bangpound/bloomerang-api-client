<?php

namespace Bangpound\Bloomerang\Api\Tests\Write;

use Bangpound\Bloomerang\Api\Write\CustomValueTranslator;
use Bangpound\Bloomerang\Api\Write\UntranslatableRecord;
use PHPUnit\Framework\TestCase;

class CustomValueTranslatorTest extends TestCase
{
    private const PICK_TYPES = [
        20481 => 'Freeform',
        20483 => 'PickOne',
        17408 => 'PickMultiple',
    ];

    private function translator(): CustomValueTranslator
    {
        return new CustomValueTranslator(self::PICK_TYPES);
    }

    /**
     * Freeform takes the inner STRING. Taking Value.Id here would send an
     * option id for a field that has no options.
     */
    public function testFreeformTakesTheInnerString(): void
    {
        $result = $this->translator()->translate([
            'FieldId' => 20481,
            'FieldText' => 'Fee Amount',
            'Value' => ['Id' => 985610243, 'Value' => '$0.75'],
        ]);

        $this->assertSame(['FieldId' => 20481, 'Value' => '$0.75'], $result);
    }

    /**
     * PickOne takes Value.Id. Taking the string would fail to resolve, or worse
     * would create a new option.
     */
    public function testPickOneTakesTheOptionId(): void
    {
        $result = $this->translator()->translate([
            'FieldId' => 20483,
            'FieldText' => 'Donation Frequency',
            'Value' => ['Id' => 21505, 'Value' => 'Monthly'],
        ]);

        $this->assertSame(['FieldId' => 20483, 'ValueId' => 21505], $result);
    }

    public function testPickMultipleTakesEveryOptionId(): void
    {
        $result = $this->translator()->translate([
            'FieldId' => 17408,
            'Value' => [['Id' => 31, 'Value' => 'A'], ['Id' => 32, 'Value' => 'B']],
        ]);

        $this->assertSame(['FieldId' => 17408, 'ValueIds' => [31, 32]], $result);
    }

    /**
     * An unknown field must NOT be guessed. Guessing Freeform on a pick list
     * sends a string where an id belongs; guessing PickOne on a freeform field
     * sends null and corrupts the record -- which the CLI's own config comment
     * warns about in as many words.
     */
    public function testAnUnknownFieldIsRefusedRatherThanGuessed(): void
    {
        $this->expectException(UntranslatableRecord::class);
        $this->expectExceptionMessageMatches('/99999/');

        $this->translator()->translate([
            'FieldId' => 99999,
            'Value' => ['Id' => 1, 'Value' => 'x'],
        ]);
    }

    public function testAnUnrecognisedPickTypeIsRefused(): void
    {
        $translator = new CustomValueTranslator([500 => 'SomethingNew']);

        $this->expectException(UntranslatableRecord::class);
        $this->expectExceptionMessageMatches('/SomethingNew/');

        $translator->translate(['FieldId' => 500, 'Value' => ['Id' => 1, 'Value' => 'x']]);
    }

    /**
     * A custom value with no value at all is dropped, not sent as null: the
     * field simply has nothing set.
     */
    public function testAnEmptyValueIsDropped(): void
    {
        $this->assertSame([], $this->translator()->translate([
            'FieldId' => 20481,
            'Value' => null,
        ]));
    }
}
