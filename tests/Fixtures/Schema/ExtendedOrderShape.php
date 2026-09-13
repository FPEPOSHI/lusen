<?php

declare(strict_types=1);

namespace Lusen\Tests\Fixtures\Schema;

/**
 * An order as a second API version returns it: everything the first version
 * carried, one field said again, and two more on top.
 */
class ExtendedOrderShape extends OrderShape
{
    use AuditedShape;

    /** The reference, as the second version spells it. */
    public string $reference;

    /**
     * Where the order stands.
     *
     * @example paid
     */
    public string $state;

    /** @example {"count": 2} */
    public array $totals;
}
