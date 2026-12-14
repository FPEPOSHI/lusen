<?php

declare(strict_types=1);

namespace Lusen\Tests\Fixtures;

use Dedoc\Scramble\Attributes\ExcludeAllRoutesFromDocs;

/**
 * Hidden from Scramble's reference, and declaring none of the actions its
 * routes reach: every one is inherited.
 */
#[ExcludeAllRoutesFromDocs]
final class ScrambledHiddenController extends ScrambledBaseController {}
