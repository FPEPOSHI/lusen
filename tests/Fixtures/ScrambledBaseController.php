<?php

declare(strict_types=1);

namespace Lusen\Tests\Fixtures;

/**
 * Actions a subclass reuses under routes of its own, the way one document
 * type's controller is extended for a sibling type that shares its screens.
 */
class ScrambledBaseController
{
    /**
     * List notes
     */
    public function index(): void {}

    /**
     * Show a note
     */
    public function show(): void {}
}
