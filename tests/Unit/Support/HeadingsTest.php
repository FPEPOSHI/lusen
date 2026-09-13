<?php

declare(strict_types=1);

use Lusen\Support\Headings;

it('moves the shallowest heading to the level asked for and keeps the spacing below it', function (): void {
    $demoted = Headings::demote("Intro\n\n## Rules\n\ntext\n\n### Detail\n", 4);

    expect($demoted)->toBe("Intro\n\n#### Rules\n\ntext\n\n##### Detail\n");
});

it('leaves prose whose headings already sit deep enough alone', function (): void {
    expect(Headings::demote("#### Deep\n", 3))->toBe("#### Deep\n")
        ->and(Headings::demote('no headings here', 3))->toBe('no headings here');
});

it('does not read a hash inside a code fence as a heading', function (): void {
    $markdown = "## Shell\n\n```bash\n# a comment\n```\n";

    expect(Headings::demote($markdown, 4))->toBe("#### Shell\n\n```bash\n# a comment\n```\n");
});

it('stops at the deepest level markdown has', function (): void {
    expect(Headings::demote("##### Five\n", 6))->toBe("###### Five\n")
        ->and(Headings::demote("# One\n\n###### Six\n", 3))->toBe("### One\n\n###### Six\n");
});
