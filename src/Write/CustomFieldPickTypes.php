<?php

namespace Bangpound\Bloomerang\Api\Write;

use Bangpound\Bloomerang\Api\Client;

/**
 * FieldId => PickType, from Bloomerang itself.
 *
 * This is the entire rule for writing a custom value:
 *
 *     Freeform     -> {FieldId, Value}     the inner string
 *     PickOne      -> {FieldId, ValueId}   the option id
 *     PickMultiple -> {FieldId, ValueIds}
 *
 * Deriving it matters. The same three-way choice is hardcoded in the CLI today,
 * once in postTransaction() and once in modifyConstituent() -- the latter with
 * a hand-written exception for a field whose identity nobody had established.
 * (It is Birth Year: DataType Year, PickType Freeform, and the only Freeform
 * field among the constituent custom values that command rewrites.) A field's
 * PickType changing, or a new field entering the set, would silently produce a
 * malformed write; asking Bloomerang cannot drift.
 */
final class CustomFieldPickTypes
{
    /** @var array<string, array<int, string>> */
    private array $cache = [];

    public function __construct(private readonly Client $client)
    {
    }

    /** @return array<int, string> FieldId => PickType */
    public function forType(string $type): array
    {
        if (isset($this->cache[$type])) {
            return $this->cache[$type];
        }

        $response = $this->client->getCustomFieldsByType($type);
        $map = [];
        foreach ($response['Results'] ?? [] as $field) {
            if (isset($field['Id'], $field['PickType'])) {
                $map[(int) $field['Id']] = (string) $field['PickType'];
            }
        }

        return $this->cache[$type] = $map;
    }
}
