<?php

namespace Bangpound\Bloomerang\Api\Write;

/**
 * A record that cannot be turned into a write body without guessing.
 *
 * Always carries what could not be translated, because the caller's job is to
 * quarantine and NAME the record rather than skip it silently.
 */
class UntranslatableRecord extends \RuntimeException
{
}
