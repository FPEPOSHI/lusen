<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Lusen\Emit\Contracts\Renderer;
use Lusen\Emit\HtmlEmitter;
use Lusen\Ir\ApiSpec;
use Lusen\Ir\Enums\ParameterLocation;
use Lusen\Ir\Parameter;
use Lusen\Ir\Schema;
use Lusen\SpecBuilder;
use Lusen\Support\Links;
use Lusen\Tests\Fixtures\OrderController;
use Lusen\Tests\Fixtures\UserController;
use Lusen\Tests\Fixtures\VersionedController;

function versionedApi(): ApiSpec
{
    return app(SpecBuilder::class)->build();
}

/**
 * Real Blade, so the views are under test rather than the emitter's
 * bookkeeping about them.
 */
function versionedHtml(string $id): string
{
    $spec = versionedApi();

    $emitter = new HtmlEmitter(
        app(Renderer::class),
        new Links('/docs', static: true, canonicalOrigin: 'https://example.com'),
    );

    return $emitter->endpoint($spec->endpoint($id), $spec);
}

beforeEach(function (): void {
    // The same operation in both versions, plus one endpoint that only v1 has
    // and one that only v2 has.
    Route::get('api/v1/users', [UserController::class, 'index'])->name('v1.users.index');
    Route::get('api/v1/exports', [OrderController::class, 'bare'])->name('v1.exports.index');
    Route::get('api/v2/users', [UserController::class, 'index'])->name('v2.users.index');
    Route::get('api/v2/orders', [OrderController::class, 'index'])->name('v2.orders.index');
});

it('finds every version the routes serve, newest first', function (): void {
    $versions = versionedApi()->versions;

    expect(array_map(fn ($v): string => $v->name, $versions))->toBe(['v2', 'v1'])
        ->and($versions[0]->current)->toBeTrue();
});

it('files each endpoint under the version its path names', function (): void {
    $spec = versionedApi();

    expect($spec->endpoint('v1.users.index')?->version)->toBe('v1')
        ->and($spec->endpoint('v2.users.index')?->version)->toBe('v2');
});

it('points an older endpoint at its newer edition', function (): void {
    expect(versionedApi()->endpoint('v1.users.index')?->supersededBy)->toBe('v2.users.index');
});

it('leaves the current version pointing nowhere', function (): void {
    expect(versionedApi()->endpoint('v2.users.index')?->supersededBy)->toBeNull();
});

it('points nowhere when the operation was not carried over', function (): void {
    expect(versionedApi()->endpoint('v1.exports.index')?->supersededBy)->toBeNull();
});

it('groups by version, newest version first, naming the version only where two versions share a name', function (): void {
    $spec = versionedApi();
    $groups = array_map(
        fn ($group): string => $spec->groupTitle($group),
        $spec->groups,
    );

    expect($groups)->toBe(['Orders', 'Users (v2)', 'Exports', 'Users (v1)']);
});

it('puts the version an author pinned as current first, whatever its number', function (): void {
    config()->set('lusen.versions.current', 'v1');

    $spec = versionedApi();

    expect(array_map(fn ($group): string => $group->version ?? '', $spec->groups))->toBe(['v1', 'v1', 'v2', 'v2']);
});

it('gives each version of a group its own anchor', function (): void {
    $slugs = array_map(fn ($group): string => $group->slug(), versionedApi()->groups);

    expect($slugs)->toContain('v2-users')->toContain('v1-users');
});

it('never invents a group called V4', function (): void {
    // The old skip list stopped at v3, so a fourth version took its own name
    // as the group for every endpoint under it.
    Route::get('api/v4/widgets', [OrderController::class, 'bare'])->name('v4.widgets.index');

    expect(versionedApi()->endpoint('v4.widgets.index')?->group)->toBe('Widgets');
});

it('deprecates every endpoint in a version configured as deprecated', function (): void {
    config()->set('lusen.versions.deprecated', ['v1' => '2026-06-01']);

    $spec = versionedApi();

    expect($spec->endpoint('v1.users.index')?->deprecated)->toBeTrue()
        ->and($spec->endpoint('v2.users.index')?->deprecated)->toBeFalse()
        ->and($spec->apiVersion('v1')?->sunset)->toBe('2026-06-01');
});

it('does not recommend a version the author has not made current', function (): void {
    // v2 is present but pinned as not-the-one-to-use, so v1 readers are not
    // sent to it.
    config()->set('lusen.versions.current', 'v1');

    $spec = versionedApi();

    expect($spec->currentVersion()?->name)->toBe('v1')
        ->and($spec->endpoint('v1.users.index')?->supersededBy)->toBeNull();
});

it('documents nothing as versioned when detection is off', function (): void {
    config()->set('lusen.versions.enabled', false);

    $spec = versionedApi();

    expect($spec->versions)->toBe([])
        ->and($spec->isVersioned())->toBeFalse()
        ->and($spec->endpoint('v1.users.index')?->version)->toBeNull()
        ->and($spec->groups[0]->version)->toBeNull();
});

it('takes a declared version when the path has none', function (): void {
    Route::get('api/reports', [VersionedController::class, 'index'])->name('reports.index');

    expect(versionedApi()->endpoint('reports.index')?->version)->toBe('v9');
});

it('leaves a single-version api scoped exactly as it was', function (): void {
    // One version is not worth disambiguating: the groups, their anchors and
    // their names must come out identical to an unversioned API's.
    config()->set('lusen.routes.exclude', ['api/v2/*']);

    $spec = versionedApi();

    expect($spec->isVersioned())->toBeFalse()
        ->and(array_map(fn ($group): string => $group->displayName(), $spec->groups))->toBe(['Exports', 'Users'])
        ->and($spec->groups[1]->slug())->toBe('users')
        ->and($spec->groups[1]->version)->toBeNull()
        // The endpoint still knows which version it serves; only the
        // presentation stops mentioning it.
        ->and($spec->endpoint('v1.users.index')?->version)->toBe('v1');
});

it('badges the version on the endpoint page', function (): void {
    expect(versionedHtml('v1.users.index'))->toMatch('/<span[^>]*>\s*v1\s*<\/span>/');
});

it('sends a reader on an old page to the newer one', function (): void {
    expect(versionedHtml('v1.users.index'))
        ->toContain('A newer version of this operation is available')
        ->toContain('href="/docs/endpoints/v2-users-index.html"')
        ->toContain('GET /api/v2/users');
});

it('leaves the current version without a notice to chase', function (): void {
    expect(versionedHtml('v2.users.index'))->not->toContain('A newer version of this operation');
});

it('breadcrumbs to the group of the right version', function (): void {
    // The group's slug carries the version, so a breadcrumb rebuilt from the
    // group name alone would point at a page that is not there.
    expect(versionedHtml('v1.users.index'))
        ->toContain('href="/docs/groups/v1-users.html"')
        ->toContain('>Users (v1)</a>');
});

it('heads each run of sidebar groups with its version and standing', function (): void {
    config()->set('lusen.versions.deprecated', ['v1']);

    $html = versionedHtml('v1.users.index');

    // One heading per version, not a "(v1)" suffix on every group label.
    expect($html)->toMatch('/<span[^>]*>\s*v2\s*<\/span>/')
        ->toMatch('/<span[^>]*>\s*v1 \(deprecated\)\s*<\/span>/');
});

it('puts the two editions of a changed operation in columns', function (): void {
    // Real Blade over the pair VersionDiffTest compares. A list of sentences
    // each saying "no longer accepts the body parameter x" is nine things to
    // hold in your head while reading the parameter table underneath; the same
    // nine as rows are one column to run an eye down.
    $spec = versionSpec(
        v1Parameters: [new Parameter('payment_method', ParameterLocation::Body, Schema::string(), required: true)],
        v2Parameters: [new Parameter('payment_methods', ParameterLocation::Body, Schema::arrayOf(Schema::string()), required: true)],
    );

    $html = (new HtmlEmitter(app(Renderer::class), new Links('/docs', static: true)))
        ->endpoint($spec->endpoint('v2.orders.store'), $spec);

    expect($html)->toContain('Changed since <code>v1</code>')
        // The versions are the column headings: "before" and "after" name
        // nothing a reader can look up.
        ->toContain('>v1</th>')
        ->toContain('>v2</th>')
        ->toContain('body <code>payment_method</code>')
        ->toContain('string, required')
        // The side a thing was not on.
        ->toContain('—');
});

it('puts a version switcher above the sidebar groups', function (): void {
    $html = versionedHtml('v1.users.index');

    // Bound to the page: a v1 page starts the sidebar scoped to v1, whatever
    // the reader last chose somewhere else.
    expect($html)->toContain('data-lusen-version-switch="page"')
        ->toContain('<option value="v1" data-href="" selected>')
        // Choosing v2 goes to v2's edition of this very operation.
        ->toContain('<option value="v2" data-href="/docs/endpoints/v2-users-index.html"')
        // The script needs to know which groups belong to which version.
        ->toContain('<li data-lusen-group data-version="v1">');
});

it('hides the switcher until the script can scope anything', function (): void {
    // With JavaScript off the sidebar keeps every version under a heading
    // each, which is the whole API in one document. A select that filters
    // nothing would be a dead control beside a list that already works.
    expect(versionedHtml('v1.users.index'))
        ->toMatch('/data-lusen-version-switch="page" hidden/');
});

it('offers no version switcher to an API with one version', function (): void {
    config()->set('lusen.routes.exclude', ['api/v2/*']);

    expect(versionedHtml('v1.users.index'))->not->toContain('data-lusen-version-switch');
});

it('keeps the heading outline intact on a versioned page', function (): void {
    preg_match_all('/<h([1-6])/', versionedHtml('v1.users.index'), $matches);

    $levels = array_map(intval(...), $matches[1]);
    $previous = 0;

    foreach ($levels as $level) {
        // A skipped level is a real accessibility defect, and the version
        // notice sits between the badges and the first heading.
        expect($level)->toBeLessThanOrEqual($previous + 1);
        $previous = $level;
    }

    expect($levels[0])->toBe(1);
});
