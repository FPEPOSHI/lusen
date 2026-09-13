<?php

declare(strict_types=1);

namespace Lusen\Tests\Fixtures\Schema;

use Dedoc\Scramble\Attributes\SchemaName;

/**
 * A shape that asks to be called something other than its class. The
 * attribute's class is deliberately not installed; it is read by name.
 */
#[SchemaName('Money')]
class NamedShape
{
    public string $currency;
}
