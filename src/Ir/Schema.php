<?php

declare(strict_types=1);

namespace Lusen\Ir;

use Lusen\Ir\Enums\SchemaType;
use Lusen\Support\Data;

/**
 * A JSON-Schema-shaped description of one value.
 *
 * Deliberately narrower than JSON Schema: only what the emitters can render
 * well. Anything exotic belongs in an extractor's own representation, not here.
 */
final readonly class Schema
{
    /**
     * @param  list<string|int|float|bool>  $enum
     * @param  array<string, Schema>  $properties
     * @param  list<string>  $required  names of required properties, for object schemas
     * @param  array<string, string|int|float|bool>  $constraints  min, max, minLength, maxLength, pattern
     * @param  string|null  $title  the name this shape is known by - a resource's own,
     *                              minus the `Resource` suffix. Emitters that can name a
     *                              type use it; everything else ignores it.
     * @param  list<Schema>  $oneOf  every shape this value may take, when it may take
     *                               more than one. The schema itself reads as the first
     *                               of them, so a consumer with no notion of a union
     *                               sees the shape the author led with; see union().
     */
    public function __construct(
        public SchemaType $type = SchemaType::String,
        public ?string $format = null,
        public bool $nullable = false,
        public array $enum = [],
        public ?Schema $items = null,
        public array $properties = [],
        public array $required = [],
        public array $constraints = [],
        public mixed $example = null,
        public ?string $description = null,
        public ?string $title = null,
        public array $oneOf = [],
    ) {}

    public static function string(?string $format = null): self
    {
        return new self(type: SchemaType::String, format: $format);
    }

    public static function integer(): self
    {
        return new self(type: SchemaType::Integer);
    }

    public static function number(): self
    {
        return new self(type: SchemaType::Number);
    }

    public static function boolean(): self
    {
        return new self(type: SchemaType::Boolean);
    }

    /**
     * @param  array<string, Schema>  $properties
     * @param  list<string>  $required
     */
    public static function object(array $properties = [], array $required = []): self
    {
        return new self(type: SchemaType::Object, properties: $properties, required: $required);
    }

    public static function arrayOf(Schema $items): self
    {
        return new self(type: SchemaType::Array, items: $items);
    }

    /**
     * A value that may take any of several shapes: `array{...}|ApiError`.
     *
     * Reads as its first member, which is the one the author led with (the
     * success body, in that spelling), so everything with no notion of a
     * union - the field tables, the examples, the diff - sees exactly the
     * shape it saw before unions were kept. The members are all there for
     * the emitters that can say "one of". Untitled on purpose: a union is not
     * a named shape, its members may be.
     *
     * @param  list<Schema>  $members
     */
    public static function union(array $members): self
    {
        $first = $members[0];

        return new self(
            type: $first->type,
            format: $first->format,
            nullable: $first->nullable,
            enum: $first->enum,
            items: $first->items,
            properties: $first->properties,
            required: $first->required,
            constraints: $first->constraints,
            example: $first->example,
            description: $first->description,
            title: null,
            oneOf: $members,
        );
    }

    /**
     * @param  list<string|int|float|bool>  $values
     */
    public static function enum(array $values, SchemaType $type = SchemaType::String): self
    {
        return new self(type: $type, enum: $values);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $items = Data::nullableMap($data, 'items');

        return new self(
            type: SchemaType::from(Data::string($data, 'type', 'string')),
            format: Data::nullableString($data, 'format'),
            nullable: Data::bool($data, 'nullable'),
            enum: Data::scalars($data, 'enum'),
            items: $items === null ? null : self::fromArray($items),
            properties: array_map(
                static fn (array $property): self => self::fromArray($property),
                Data::mapOfMaps($data, 'properties'),
            ),
            required: Data::strings($data, 'required'),
            constraints: Data::scalarMap($data, 'constraints'),
            example: $data['example'] ?? null,
            description: Data::nullableString($data, 'description'),
            title: Data::nullableString($data, 'title'),
            oneOf: array_map(
                static fn (array $member): self => self::fromArray($member),
                Data::maps($data, 'oneOf'),
            ),
        );
    }

    public function withExample(mixed $example): self
    {
        return new self(
            type: $this->type,
            format: $this->format,
            nullable: $this->nullable,
            enum: $this->enum,
            items: $this->items,
            properties: $this->properties,
            required: $this->required,
            constraints: $this->constraints,
            example: $example,
            description: $this->description,
            title: $this->title,
            oneOf: $this->oneOf,
        );
    }

    /**
     * Names this shape.
     *
     * Only a resource has a name worth carrying: it is what a generated
     * client will call the type, so it comes from the class the shape was
     * read out of rather than from anything an emitter invents.
     */
    public function titled(?string $title): self
    {
        return new self(
            type: $this->type,
            format: $this->format,
            nullable: $this->nullable,
            enum: $this->enum,
            items: $this->items,
            properties: $this->properties,
            required: $this->required,
            constraints: $this->constraints,
            example: $this->example,
            description: $this->description,
            title: $title,
            oneOf: $this->oneOf,
        );
    }

    public function asNullable(): self
    {
        return $this->nullable ? $this : new self(
            type: $this->type,
            format: $this->format,
            nullable: true,
            enum: $this->enum,
            items: $this->items,
            properties: $this->properties,
            required: $this->required,
            constraints: $this->constraints,
            example: $this->example,
            description: $this->description,
            title: $this->title,
            oneOf: $this->oneOf,
        );
    }

    /**
     * Keeps an existing description: the field's own docblock is more specific
     * than anything a caller could add around it.
     */
    public function describedAs(?string $description): self
    {
        if ($description === null || $description === '' || $this->description !== null) {
            return $this;
        }

        return new self(
            type: $this->type,
            format: $this->format,
            nullable: $this->nullable,
            enum: $this->enum,
            items: $this->items,
            properties: $this->properties,
            required: $this->required,
            constraints: $this->constraints,
            example: $this->example,
            description: $description,
            title: $this->title,
            oneOf: $this->oneOf,
        );
    }

    /**
     * Human-readable one-liner for the docs UI parameter table, e.g.
     * "string, max 255" or "integer, 1-100".
     */
    public static function any(): self
    {
        return new self(type: SchemaType::Any);
    }

    /**
     * The shape of a value somebody wrote down - a `@response` body given as
     * JSON rather than as a type. Read from the value alone: an object's keys
     * are its properties, a list is typed by its first item, and null is
     * `any`, since one null says nothing about what the field holds when it
     * is set. Nothing is marked required: one example cannot say which of
     * its fields are always there.
     */
    public static function fromValue(mixed $value): self
    {
        if (is_array($value) && array_is_list($value)) {
            return self::arrayOf($value === [] ? self::any() : self::fromValue($value[0]));
        }

        if (is_array($value)) {
            $properties = [];

            foreach ($value as $key => $item) {
                $properties[(string) $key] = self::fromValue($item);
            }

            return self::object($properties);
        }

        return match (true) {
            is_bool($value) => self::boolean(),
            is_int($value) => self::integer(),
            is_float($value) => self::number(),
            is_string($value) => self::string(),
            default => self::any(),
        };
    }

    public function label(): string
    {
        $parts = [$this->type === SchemaType::Any ? 'any' : $this->type->value];

        if ($this->format !== null) {
            $parts[0] = "{$this->type->value}<{$this->format}>";
        }

        if ($this->enum !== []) {
            $parts[] = 'one of '.implode(', ', array_map(
                static fn (string|int|float|bool $v): string => is_bool($v) ? ($v ? 'true' : 'false') : (string) $v,
                $this->enum,
            ));
        }

        foreach (['min', 'max', 'minLength', 'maxLength'] as $key) {
            if (isset($this->constraints[$key])) {
                $parts[] = "{$key} {$this->constraints[$key]}";
            }
        }

        if ($this->nullable) {
            $parts[] = 'nullable';
        }

        if (count($this->oneOf) > 1) {
            $parts[] = 'or '.implode(', ', array_map(
                static fn (self $other): string => $other->title ?? $other->label(),
                array_slice($this->oneOf, 1),
            ));
        }

        return implode(', ', $parts);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type->value,
            'format' => $this->format,
            'nullable' => $this->nullable ?: null,
            'enum' => $this->enum ?: null,
            'items' => $this->items?->toArray(),
            'properties' => $this->properties === []
                ? null
                : array_map(static fn (self $s): array => $s->toArray(), $this->properties),
            'required' => $this->required ?: null,
            'constraints' => $this->constraints ?: null,
            'example' => $this->example,
            'description' => $this->description,
            'title' => $this->title,
            'oneOf' => $this->oneOf === []
                ? null
                : array_map(static fn (self $s): array => $s->toArray(), $this->oneOf),
        ], static fn (mixed $v): bool => $v !== null);
    }
}
