<?php

declare(strict_types=1);

use Lusen\Support\Links;
use Lusen\Support\VersionSwitch;

function switchLinks(): Links
{
    return new Links('/docs', static: true);
}

/**
 * @param  list<array{name: string, label: string, href: string|null, selected: bool}>  $options
 * @return array<string, string|null>
 */
function hrefs(array $options): array
{
    $hrefs = [];

    foreach ($options as $option) {
        $hrefs[$option['name']] = $option['href'];
    }

    return $hrefs;
}

it('offers nothing at all for an API with one version', function (): void {
    $switch = VersionSwitch::for(fixtureSpec(), switchLinks(), 'endpoint:users.index');

    expect($switch->options)->toBe([])
        ->and($switch->selected)->toBeNull()
        ->and($switch->bound)->toBeFalse();
});

it('offers every version, named the way the version list names it', function (): void {
    $switch = VersionSwitch::for(versionedFixtureSpec(), switchLinks(), 'endpoint:v1.users.index');

    expect(array_column($switch->options, 'name'))->toBe(['v2', 'v1'])
        ->and(array_column($switch->options, 'label'))->toBe(['v2', 'v1 (deprecated)']);
});

it('starts on the version the open page belongs to, not on the current one', function (): void {
    $switch = VersionSwitch::for(versionedFixtureSpec(), switchLinks(), 'endpoint:v1.users.index');

    expect($switch->selected)->toBe('v1')
        ->and($switch->bound)->toBeTrue()
        ->and(array_column($switch->options, 'selected'))->toBe([false, true]);
});

it('leads to the same operation in the other version', function (): void {
    $switch = VersionSwitch::for(versionedFixtureSpec(), switchLinks(), 'endpoint:v1.users.index');

    // Paired on method plus the version-free path, which is what makes
    // `GET api/v1/users` and `GET api/v2/users` two editions of one thing.
    expect(hrefs($switch->options))->toBe([
        'v2' => '/docs/endpoints/v2-users-index.html',
        // The version being read leads nowhere: it is where the reader is.
        'v1' => null,
    ]);
});

it('falls back to a group when the other version has no edition of the operation', function (): void {
    // v2 has no exports at all, so the nearest thing to "exports in v2" is
    // where v2 starts. Sending the reader to the index would throw away the
    // one thing they said, which is that they want v2.
    $switch = VersionSwitch::for(versionedFixtureSpec(), switchLinks(), 'endpoint:v1.exports.index');

    expect(hrefs($switch->options)['v2'])->toBe('/docs/groups/v2-users.html');
});

it('leads from a group page to the same group in the other version', function (): void {
    $switch = VersionSwitch::for(versionedFixtureSpec(), switchLinks(), 'group:v1-users');

    expect($switch->selected)->toBe('v1')
        ->and($switch->bound)->toBeTrue()
        ->and(hrefs($switch->options)['v2'])->toBe('/docs/groups/v2-users.html');
});

it('only scopes the sidebar on a page that belongs to no version', function (): void {
    // An introduction is not v1's or v2's, so there is nowhere to go and the
    // selection is a preference rather than a fact about the page.
    $switch = VersionSwitch::for(versionedFixtureSpec(), switchLinks(), 'page:introduction');

    expect($switch->selected)->toBe('v2')
        ->and($switch->bound)->toBeFalse()
        ->and(hrefs($switch->options))->toBe(['v2' => null, 'v1' => null]);
});

it('addresses the runtime renderer by anchor, like every other link', function (): void {
    $switch = VersionSwitch::for(versionedFixtureSpec(), new Links('/docs'), 'endpoint:v1.users.index');

    expect(hrefs($switch->options)['v2'])->toBe('#v2-users-index');
});
