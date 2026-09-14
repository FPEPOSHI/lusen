<?php

declare(strict_types=1);

namespace Lusen\Tests\Fixtures;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Lusen\Tests\Fixtures\Requests\OrderStatus;

/**
 * A resource controller with no documentation at all, which is the common
 * case in a codebase that never got round to it.
 */
final class PlainController
{
    private string $preferred = 'q';

    public function index(): void {}

    public function store(): void {}

    public function show(): void {}

    public function update(): void {}

    public function destroy(): void {}

    public function restore(): void {}

    /**
     * An action that never adopted FormRequests. Everything this endpoint
     * accepts is written down once, here, in the reads themselves.
     */
    public function search(Request $request, Collection $cached): void
    {
        $request->input('q');
        $request->integer('page');
        $request->input('per_page', 25);
        $request->boolean('archived');
        $request->query('sort', 'created_at');
        $request->enum('status', OrderStatus::class);
        $request->input('filters.brand');
        $request->has('include_totals');

        // Reads an element, says nothing about the list.
        $request->input('items.*.sku');

        // A name nobody can read statically.
        $request->input($this->preferred);

        // Not the request: `get` is one of the most common method names in
        // PHP, and this must not become a query parameter.
        $cached->get('warm');
    }

    /**
     * The helper, for an action that did not take the request as an argument.
     */
    public function feed(): void
    {
        request()->input('since');
    }
}
