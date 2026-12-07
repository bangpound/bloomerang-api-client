<?php

namespace Bangpound\Bloomerang\Api\Write;

/**
 * A record that cannot be turned into a write body without guessing.
 *
 * The message names the record's Id and the field that could not be
 * classified, because the caller's job is to quarantine and NAME the record
 * rather than skip it silently.
 */
class UntranslatableRecord extends \RuntimeException
{
}
