<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Lusen\Extract\AttributeExtractor;
use Lusen\Extract\ControllerExtractor;
use Lusen\Extract\FormRequestExtractor;
use Lusen\Extract\ResourceExtractor;
use Lusen\Extract\RouteExtractor;
use Lusen\Ir\ApiSpec;
use Lusen\Ir\Enums\ParameterLocation;
use Lusen\Ir\Enums\SchemaType;
use Lusen\Ir\Parameter;
use Lusen\SpecBuilder;
use Lusen\Support\Ast;
use Lusen\Tests\Fixtures\PlainController;
use Lusen\Tests\Fixtures\ScrambledBaseController;
use Lusen\Tests\Fixtures\ScrambledChildController;
use Lusen\Tests\Fixtures\ScrambledController;
use Lusen\Tests\Fixtures\ScrambledHiddenController;

function scrambledSpec(): ApiSpec
{
    return app(SpecBuilder::class)->build();
}

function scrambledParam(string $id, string $name): ?Parameter
{
    foreach (scrambledSpec()->endpoint($id)?->parameters ?? [] as $parameter) {
        if ($parameter->name === $name) {
            return $parameter;
        }
    }

    return null;
}

beforeEach(function (): void {
    Route::get('api/clients', [ScrambledController::class, 'index'])->name('clients.index');
    Route::get('api/clients/{id}', [ScrambledController::class, 'show'])->name('clients.show');
    Route::get('api/clients/ours', [ScrambledController::class, 'ours'])->name('clients.ours');
    Route::post('api/clients/{id}/refuse', [ScrambledController::class, 'refuse'])->name('clients.refuse');
    Route::get('api/clients/{id}/file', [ScrambledController::class, 'download'])->name('clients.download');
    Route::post('api/clients/{id}/merge', [ScrambledController::class, 'merge'])->name('clients.merge');
});

it('reads attributes whose class is not installed at all', function (): void {
    // Nothing declares Dedoc\Scramble\Attributes\Group; reflection still
    // reports its name and arguments, which is what makes this work for a
    // codebase that has already dropped the dependency.
    expect(class_exists('Dedoc\\Scramble\\Attributes\\Group'))->toBeFalse()
        ->and(scrambledSpec()->endpoint('clients.index')?->group)->toBe('Klienti');
});

it('reads the group description as the group\'s landing copy', function (): void {
    expect(scrambledSpec()->groups[0]->description)->toBe('Clients, in the team\'s own words.');
});

it('reads the group weight as the group order', function (): void {
    // An API that already told Scramble which group comes first should not
    // have to say it twice.
    $group = scrambledSpec()->groups[0];

    expect($group->name)->toBe('Klienti')
        ->and($group->order)->toBe(4);
});

it('treats Scramble\'s unweighted default as no order at all', function (): void {
    // Scramble spells "no weight" as PHP_INT_MAX; carrying that into the IR
    // would serialize a nineteen-digit number meaning nothing.
    Route::get('api/widgets', [PlainController::class, 'index'])->name('widgets.index');

    $weightless = array_values(array_filter(
        scrambledSpec()->groups,
        fn ($group): bool => $group->name !== 'Klienti' && $group->name !== 'Lusen has the last word',
    ));

    expect($weightless[0]->order)->toBeNull();
});

it('documents a response per status, with a schema read from the declared type', function (): void {
    $responses = scrambledSpec()->endpoint('clients.index')?->responses ?? [];

    $statuses = array_map(fn ($response): int => $response->status, $responses);

    expect($statuses)->toBe([200, 422])
        ->and($responses[0]->description)->toBe('A page of clients.')
        ->and($responses[0]->schema?->properties['data']->properties['currency']->type)->toBe(SchemaType::String);
});

it('keeps a response whose type says nothing, for its description alone', function (): void {
    $responses = scrambledSpec()->endpoint('clients.index')?->responses ?? [];

    expect($responses[1]->status)->toBe(422)
        ->and($responses[1]->description)->toBe('The dates were unusable.')
        ->and($responses[1]->schema)->toBeNull();
});

it('keeps the docblock body when the attribute only describes the status', function (): void {
    // The description is the attribute's; the shape is still the docblock's.
    // Reading the attribute as "no body" deleted the success shape of every
    // endpoint that documented its refusals this way.
    $responses = scrambledSpec()->endpoint('clients.refuse')?->responses ?? [];

    expect(array_map(fn ($r): int => $r->status, $responses))->toBe([200])
        ->and($responses[0]->description)->toBe('Also the refusal: then `status` is false and `message` says why.')
        ->and($responses[0]->schema?->properties['data']->properties['id']->type)->toBe(SchemaType::Integer);
});

it('keeps the json body of a status documented in several media types', function (): void {
    $responses = scrambledSpec()->endpoint('clients.download')?->responses ?? [];

    expect($responses)->toHaveCount(1)
        ->and($responses[0]->contentType)->toBe('application/json')
        ->and($responses[0]->description)->toBe('The file as JSON, when asked for.')
        ->and($responses[0]->schema?->properties['id']->type)->toBe(SchemaType::Integer);
});

it('documents a query parameter, appending the default to the description', function (): void {
    $limit = scrambledParam('clients.index', 'limit');

    expect($limit?->in)->toBe(ParameterLocation::Query)
        ->and($limit->schema->type)->toBe(SchemaType::Integer)
        ->and($limit->schema->example)->toBe(20)
        // The schema has nowhere to keep a default, and a caller needs it.
        ->and($limit->description)->toBe('How many per page. Defaults to `20`.');
});

it('leaves a parameter with no default alone', function (): void {
    expect(scrambledParam('clients.index', 'cursor')?->description)->toBe('Where to resume from.');
});

it('describes a path parameter and keeps it required whatever the attribute says', function (): void {
    $id = scrambledParam('clients.show', 'id');

    expect($id?->in)->toBe(ParameterLocation::Path)
        ->and($id->required)->toBeTrue()
        ->and($id->description)->toBe('The client id.')
        ->and($id->schema->example)->toBe(42);
});

it('lets Lusen own attributes overrule the foreign ones', function (): void {
    expect(scrambledSpec()->endpoint('clients.ours')?->group)->toBe('Lusen has the last word');
});

it('gives Lusen own attribute the same reach, through the same reader', function (): void {
    // #[ApiResponse(type:)] is not a Scramble concept - it is ours, taking the
    // grammar `@response` already uses, so nobody has to keep a foreign
    // attribute around just to describe a body.
    $responses = scrambledSpec()->endpoint('clients.ours')?->responses ?? [];

    expect(array_map(fn ($r): int => $r->status, $responses))->toBe([200, 404])
        ->and($responses[0]->schema?->properties['items']->items?->type)->toBe(SchemaType::String)
        ->and($responses[1]->schema?->properties['currency']->type)->toBe(SchemaType::String);
});

it('generates an example from the declared type when none is written', function (): void {
    $example = scrambledSpec()->endpoint('clients.ours')?->responses[0]->examples[0] ?? null;

    expect($example?->value)->toHaveKey('ok')->toHaveKey('items');
});

it('reads scramble attributes with nothing configured at all', function (): void {
    // The whole `attributes` section gone, as it is in an application that
    // never published the config - and as it effectively is in one that
    // published it before this support existed, since Laravel merges a
    // published file over ours whole rather than key by key.
    config()->set('lusen.attributes', null);

    expect(scrambledSpec()->endpoint('clients.index')?->group)->toBe('Klienti');
});

it('cannot lose scramble because an app listed its own namespace', function (): void {
    // The failure this is here to stop: `external` used to be the entire
    // list, so adding one namespace to it removed every namespace Lusen
    // ships. Config adds to the built-ins now, never replaces them.
    config()->set('lusen.attributes.external', ['Acme\\Docs\\Attributes\\']);

    expect(scrambledSpec()->endpoint('clients.index')?->group)->toBe('Klienti');
});

it('reads them even when a published extractor list has never heard of the reader', function (): void {
    // A published `extractors` array is a snapshot of the pipeline the day
    // somebody ran vendor:publish. This is that array from before the foreign
    // attribute reader existed.
    config()->set('lusen.extractors', [
        RouteExtractor::class,
        ControllerExtractor::class,
        FormRequestExtractor::class,
        ResourceExtractor::class,
        AttributeExtractor::class,
    ]);

    expect(scrambledSpec()->endpoint('clients.index')?->group)->toBe('Klienti');
});

it('still lets Lusen own attributes win when the reader was put back', function (): void {
    // Restoring it must not cost the ordering invariant: it goes in before
    // AttributeExtractor, so an #[ApiDoc] still overrules a foreign group.
    config()->set('lusen.extractors', [
        RouteExtractor::class,
        ControllerExtractor::class,
        AttributeExtractor::class,
    ]);

    expect(scrambledSpec()->endpoint('clients.ours')?->group)->toBe('Lusen has the last word');
});

it('ignores them all when the application says so', function (): void {
    config()->set('lusen.attributes.read_external', false);

    expect(scrambledSpec()->endpoint('clients.index')?->group)->not->toBe('Klienti');
});

it('leaves out an action Scramble was told to exclude', function (): void {
    $spec = scrambledSpec();

    expect($spec->endpoint('clients.merge'))->toBeNull()
        ->and($spec->endpoint('clients.refuse'))->not->toBeNull();
});

it('leaves out every route of a controller Scramble was told to exclude, inherited actions included', function (): void {
    // The attribute sits on the route's controller and every action is
    // declared on its parent, so reading the declaring class would miss it.
    Route::get('api/notes', [ScrambledBaseController::class, 'index'])->name('notes.index');
    Route::get('api/drafts', [ScrambledHiddenController::class, 'index'])->name('drafts.index');
    Route::get('api/drafts/{id}', [ScrambledHiddenController::class, 'show'])->name('drafts.show');

    $spec = scrambledSpec();

    expect($spec->endpoint('drafts.index'))->toBeNull()
        ->and($spec->endpoint('drafts.show'))->toBeNull()
        ->and($spec->endpoint('notes.index'))->not->toBeNull();
});

it('counts the route\'s controller as read, so hiding it later invalidates the cache', function (): void {
    // The action lives in the parent's file, but the exclusion is read off the
    // child's. Were that file not among the dependencies, adding the
    // attribute would leave a warm build serving the endpoint it just hid.
    Route::get('api/copies', [ScrambledChildController::class, 'index'])->name('copies.index');

    $sourceFiles = scrambledSpec()->endpoint('copies.index')->sourceFiles ?? [];

    expect($sourceFiles)->toContain(Ast::fileFor(ScrambledChildController::class));
});

it('documents excluded routes when other tools\' attributes are switched off', function (): void {
    config()->set('lusen.attributes.read_external', false);

    expect(scrambledSpec()->endpoint('clients.merge'))->not->toBeNull();
});
