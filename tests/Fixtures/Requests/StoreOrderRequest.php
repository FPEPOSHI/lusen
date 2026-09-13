<?php

declare(strict_types=1);

namespace Lusen\Tests\Fixtures\Requests;

use Illuminate\Validation\Rule;
use Lusen\Tests\Fixtures\Requests\Concerns\HasShippingRules;

/**
 * Exercises every rule shape the reader is expected to survive: both string
 * and array spellings, dot and wildcard nesting, Rule::in, Rule::enum, and a
 * closure it must skip without complaint.
 *
 * It composes its answer as well, because a real FormRequest of any size does:
 * a base class through `parent::rules()`, a trait through `$this->`, and its
 * own fields last. The literal array is not the interesting case - a reader
 * that only handles the literal reports this whole request as empty.
 */
final class StoreOrderRequest extends BaseOrderRequest
{
    use HasShippingRules;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), $this->shippingRules($this->input('service', '')), [
            /**
             * Where to deliver the order.
             *
             * @example DEPOT-7
             */
            'depot' => 'required|string|max:32',
            /**
             * Which warehouse ships it, as a four-letter code.
             *
             * @example TRN1
             */
            'warehouse' => $this->warehouseRules(),
            /**
             * How many crates, at most twelve.
             *
             * @example 3
             */
            'crates' => 'required|integer|max:12',
            'email' => 'required|email|max:255',
            'reference' => ['nullable', 'string', 'size:8'],
            'quantity' => 'required|integer|between:1,99',
            'price' => ['required', 'numeric', 'min:0.01'],
            'gift' => 'boolean',
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'channel' => ['required', Rule::in(['web', 'pos'])],
            'currency' => 'required|in:USD,EUR,GBP',
            'notes' => ['sometimes', 'string', 'max:500'],
            'coupon' => ['nullable', 'string', 'regex:/^[A-Z0-9]+$/'],
            'customer' => 'required|array',
            /**
             * The name to put on the delivery note.
             *
             * @example Ada Lovelace
             */
            'customer.name' => 'required|string|max:120',
            'customer.vip' => 'nullable|boolean',
            /**
             * One entry per product. The order is not preserved.
             */
            'items' => 'required|array|min:1|max:20',
            /**
             * The catalogue id, not the SKU.
             *
             * A product withdrawn from sale is still accepted here, so an
             * order placed against an old catalogue can be replayed.
             *
             * @example 4821
             */
            'items.*.product_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:30',
            'legacy_field' => 'prohibited',
            'callback' => [static fn (): bool => true],
            'website' => 'nullable|url',
            'ships_at' => 'nullable|date',
        ]);
    }
}
