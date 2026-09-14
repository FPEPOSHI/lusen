<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Lusen\Ir\Endpoint;
use Lusen\Ir\Enums\ParameterLocation;
use Lusen\Ir\Enums\SchemaType;
use Lusen\Ir\Parameter;
use Lusen\SpecBuilder;
use Lusen\Tests\Fixtures\OrderController;
use Lusen\Tests\Fixtures\PlainController;

/**
 * Plenty of applications never adopted FormRequests: the action takes
 * `Request $request` and pulls out what it needs. Those endpoints used to
 * document no input at all - not a thinner body, no body - while the next
 * line of the controller read three fields out of the request.
 */
function searched(): ?Endpoint
{
    return app(SpecBuilder::class)->build()->endpoint('plain.search');
}

function read(string $name): ?Parameter
{
    foreach (searched()?->parameters ?? [] as $parameter) {
        if ($parameter->name === $name) {
            return $parameter;
        }
    }

    return null;
}

beforeEach(function (): void {
    Route::get('api/search', [PlainController::class, 'search'])->name('plain.search');
});

it('documents every field the action reads out of the request', function (): void {
    expect(array_map(static fn (Parameter $p): string => $p->name, searched()?->parameters ?? []))
        ->toBe(['q', 'page', 'per_page', 'archived', 'sort', 'status', 'filters', 'include_totals']);
});

it('takes the type from the reader that names one', function (): void {
    expect(read('page')?->schema->type)->toBe(SchemaType::Integer)
        ->and(read('archived')?->schema->type)->toBe(SchemaType::Boolean);
});

it('takes the type and the example from a default', function (): void {
    // A default is the one value of this field the author has actually shown
    // anybody, so it is both.
    expect(read('per_page')?->schema->type)->toBe(SchemaType::Integer)
        ->and(read('per_page')?->schema->example)->toBe(25)
        ->and(read('sort')?->schema->type)->toBe(SchemaType::String)
        ->and(read('sort')?->schema->example)->toBe('created_at');
});

it('reads the cases of an enum the action asked for', function (): void {
    expect(read('status')?->schema->enum)->toBe(['pending', 'paid', 'refunded']);
});

it('types a read that says nothing the way an untyped rule is typed', function (): void {
    // The same answer `RuleSet` gives a rule that never mentioned a type, and
    // the same one the value arrives as until something says otherwise.
    expect(read('q')?->schema->type)->toBe(SchemaType::String)
        ->and(read('include_totals')?->schema->type)->toBe(SchemaType::String);
});

it('never calls a field required because the action read it', function (): void {
    // Reading a field says the action uses it, never that a caller has to
    // send it, and a red "required" on a page for a field the endpoint is
    // happy without is worse than no row at all.
    foreach (searched()?->parameters ?? [] as $parameter) {
        expect($parameter->required)->toBeFalse();
    }
});

it('nests a dotted name the way a rule of the same name nests', function (): void {
    expect(read('filters')?->schema->type)->toBe(SchemaType::Object)
        ->and(array_keys(read('filters')?->schema->properties ?? []))->toBe(['brand']);
});

it('ignores a read on anything that is not the request', function (): void {
    // `get` is one of the most common method names in PHP; matching it on any
    // variable would document a cache lookup as a query parameter.
    expect(read('warm'))->toBeNull();
});

it('skips a name it cannot read and an element of a list', function (): void {
    // `items.*.sku` describes one element, and a read says nothing about the
    // list itself - RuleTree would otherwise build an array of objects out of
    // a leaf, which is a promise nothing here can make.
    expect(read('items'))->toBeNull()
        ->and(read('preferred'))->toBeNull();
});

it('reads the request helper too', function (): void {
    Route::get('api/feed', [PlainController::class, 'feed'])->name('plain.feed');

    $feed = app(SpecBuilder::class)->build()->endpoint('plain.feed');

    expect(array_map(static fn (Parameter $p): string => $p->name, $feed?->parameters ?? []))->toBe(['since']);
});

it('puts the reads in the body when the verb carries one', function (): void {
    Route::post('api/search', [PlainController::class, 'search'])->name('plain.search.post');

    $posted = app(SpecBuilder::class)->build()->endpoint('plain.search.post');
    $places = [];

    foreach ($posted?->parameters ?? [] as $parameter) {
        $places[$parameter->name] = $parameter->in;
    }

    expect($places['q'])->toBe(ParameterLocation::Body)
        // Except the one that named its own place.
        ->and($places['sort'])->toBe(ParameterLocation::Query);
});

it('leaves an action with a form request to its rules', function (): void {
    Route::post('api/orders', [OrderController::class, 'store'])->name('orders.store');

    $stored = app(SpecBuilder::class)->build()->endpoint('orders.store');

    // The rules are the contract. A read inside such an action is the code
    // using a field it has already validated, and a second row for it would
    // arrive without the type, the constraints or the required flag that make
    // the first one worth reading.
    expect($stored?->requestClass)->not->toBeNull()
        ->and(array_map(static fn (Parameter $p): string => $p->name, $stored?->parameters ?? []))
        ->not->toContain('q');
});
