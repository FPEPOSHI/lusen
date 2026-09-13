<?php

declare(strict_types=1);

namespace Lusen\Tests\Fixtures\Schema;

/**
 * Fields a shape picks up by using the trait, which a reader has to follow
 * the same way it follows `extends`.
 */
trait AuditedShape
{
    /** When it was made. */
    public string $created_at;
}
