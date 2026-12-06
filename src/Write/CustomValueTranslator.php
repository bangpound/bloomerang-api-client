<?php

namespace Bangpound\Bloomerang\Api\Write;

/**
 * One custom value, as read, into the shape a write accepts.
 *
 * Read shape (verified against production):
 *     {"FieldId": 20481, "FieldText": "Fee Amount", "Value": {"Id": 985610243, "Value": "$0.75"}}
 *
 * Write shape depends entirely on the field's PickType, which is why this class
 * takes the map rather than deciding for itself.
 */
final readonly class CustomValueTranslator
{
    /** @param array<int, string> $pickTypes FieldId => PickType */
    public function __construct(private array $pickTypes)
    {
    }

    /**
     * @param array<string, mixed> $customValue
     * @return array{FieldId: int, Value?: mixed, ValueId?: int, ValueIds?: list<int>}|array{}
     */
    public function translate(array $customValue): array
    {
        $fieldId = (int) ($customValue['FieldId'] ?? 0);
        $value = $customValue['Value'] ?? null;

        if ($value === null || $value === [] || $value === '') {
            return [];
        }

        if (!isset($this->pickTypes[$fieldId])) {
            throw new UntranslatableRecord(sprintf(
                'Custom field %d is not in the field list, so its write shape is unknown. '
                . 'Refusing to guess: sending a string where an option id belongs fails, '
                . 'and sending an option id for a freeform field sends null and corrupts the record.',
                $fieldId
            ));
        }

        return match ($this->pickTypes[$fieldId]) {
            'Freeform' => ['FieldId' => $fieldId, 'Value' => $value['Value'] ?? null],
            'PickOne' => ['FieldId' => $fieldId, 'ValueId' => (int) ($value['Id'] ?? 0)],
            'PickMultiple' => ['FieldId' => $fieldId, 'ValueIds' => array_map(
                static fn (array $option): int => (int) ($option['Id'] ?? 0),
                array_values($value)
            )],
            default => throw new UntranslatableRecord(sprintf(
                'Custom field %d has PickType "%s", which this translator does not know how to write.',
                $fieldId,
                $this->pickTypes[$fieldId]
            )),
        };
    }
}
