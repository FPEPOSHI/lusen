<?php

declare(strict_types=1);

namespace Lusen\Extract\Rules;

use BackedEnum;
use Illuminate\Http\Request;
use Lusen\Ir\Enums\ParameterLocation;
use Lusen\Support\Ast;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * What an action reads out of a plain `Request`.
 *
 * A FormRequest is the richest description of an input a Laravel application
 * has, and `FormRequestReader` is where most of a generated spec comes from.
 * Plenty of actions do not use one: they take `Request $request` and pull out
 * what they need. Until this, such an endpoint documented no input at all -
 * not a thinner body, no body - so a reader was told an operation takes
 * nothing when the very next line of the controller reads three fields out
 * of it.
 *
 * What a read can say is narrower than a rule, and the translation is kept
 * honest about that. `$request->integer('page')` is an integer; `input('per_page',
 * 15)` is an integer whose example is 15, because a default is the one value
 * the author has shown you; `boolean('active')` is a boolean; `enum('status',
 * Status::class)` is that enum's cases. **Nothing is ever marked required**:
 * reading a field says the action uses it, never that a caller must send it,
 * and inventing that would put a red "required" on a page for a field the
 * endpoint is perfectly happy without. A read that says nothing about the type
 * still earns the field a row, typed the way `RuleSet` types a rule that never
 * mentioned one: a string, which is what a value arrives as until something
 * says otherwise. The name is the fact worth having either way.
 *
 * The findings come out as rule strings, the same ones a FormRequest would
 * have written, so `RuleSet`, `RuleTree` and the example generator read them
 * without knowing where they came from - including the dot notation, so
 * `input('filters.status')` nests exactly as the rule `filters.status` does.
 *
 * Only calls on the action's own `Request` parameter count, or on the
 * `request()` helper. `->get()` and `->query()` are two of the most common
 * method names in PHP, and matching them on any variable would document a
 * collection lookup and a cache read as query parameters.
 */
final class RequestInputReader
{
    /**
     * The reader methods, and what each one says about the value.
     *
     * @var array<string, list<string>>
     */
    private const READERS = [
        // Whatever it is, the action reads it by that name.
        'input' => [],
        'get' => [],
        'post' => [],
        'query' => [],
        'json' => [],
        'has' => [],
        'filled' => [],
        'missing' => [],
        'whenHas' => [],
        'whenFilled' => [],
        'enum' => [],
        // Laravel's typed readers, which say exactly what they return.
        'string' => ['string'],
        'integer' => ['integer'],
        'float' => ['numeric'],
        'boolean' => ['boolean'],
        'date' => ['date'],
    ];

    /**
     * The readers that name the place as well as the field. Everything else
     * reads wherever the request carries its input, which is what the verb
     * decides.
     *
     * @var array<string, ParameterLocation>
     */
    private const PLACES = [
        'query' => ParameterLocation::Query,
        'post' => ParameterLocation::Body,
        'json' => ParameterLocation::Body,
    ];

    /**
     * @param  ParameterLocation  $default  where this endpoint carries its input
     * @return array<string, array<string, RuleSet>> location => dot-notated field => rules
     */
    public static function read(string $class, string $method, ParameterLocation $default): array
    {
        $action = Ast::declaredMethod($class, $method);

        if ($action === null) {
            return [];
        }

        $variables = self::requestVariables($action);

        $found = [];

        foreach ((new NodeFinder)->findInstanceOf($action->stmts ?? [], MethodCall::class) as $call) {
            if (! $call->name instanceof Identifier) {
                continue;
            }

            $reader = $call->name->toString();

            if (! array_key_exists($reader, self::READERS) || ! self::isRequest($call->var, $variables)) {
                continue;
            }

            $arguments = array_values(array_filter($call->args, static fn (Node $arg): bool => $arg instanceof Arg));
            $first = $arguments[0] ?? null;

            if ($first === null) {
                continue;
            }

            [$rules, $example] = self::says($reader, $arguments[1] ?? null);
            $place = (self::PLACES[$reader] ?? $default)->value;

            foreach (self::fields($first->value) as $field) {
                $found[$place][$field] = self::combine($found[$place][$field] ?? null, $rules, $example);
            }
        }

        return array_map(
            static fn (array $fields): array => array_map(
                static fn (array $found): RuleSet => new RuleSet($found['rules'], example: $found['example']),
                $fields,
            ),
            $found,
        );
    }

    /**
     * What the call says beyond the field's name: the reader's own type, and
     * anything the default value gives away.
     *
     * @return array{0: list<string>, 1: mixed}
     */
    private static function says(string $reader, ?Arg $second): array
    {
        $rules = self::READERS[$reader];

        if ($second === null) {
            return [$rules, null];
        }

        if ($reader === 'enum') {
            return [[...$rules, ...self::cases($second->value)], null];
        }

        [$fromDefault, $example] = self::fromDefault($second->value);

        return [[...$rules, ...$fromDefault], $example];
    }

    /**
     * A default is both a type and an example - the one value of this field
     * the author has actually shown anybody.
     *
     * @return array{0: list<string>, 1: mixed}
     */
    private static function fromDefault(Node $node): array
    {
        if ($node instanceof String_) {
            // An empty default types the field and illustrates nothing.
            return [['string'], $node->value === '' ? null : $node->value];
        }

        if ($node instanceof Int_) {
            return [['integer'], $node->value];
        }

        if ($node instanceof Float_) {
            return [['numeric'], $node->value];
        }

        if ($node instanceof ConstFetch) {
            $name = $node->name->toLowerString();

            return match ($name) {
                'true' => [['boolean'], true],
                'false' => [['boolean'], false],
                // `null` is how you spell "no default" in a call that needs
                // the third argument.
                default => [[], null],
            };
        }

        if ($node instanceof Array_) {
            return [['array'], null];
        }

        // A default built at runtime - a config call, a constant, a property -
        // still tells us the field is read. The name is the fact.
        return [[], null];
    }

    /**
     * A backed enum's cases are the value set. Reflection reads the class
     * without constructing anything, which is the bargain the rules reader
     * already makes for `Rule::enum`.
     *
     * @return list<string>
     */
    private static function cases(Node $node): array
    {
        if (! $node instanceof ClassConstFetch || ! $node->class instanceof Name) {
            return [];
        }

        $enum = $node->class->toString();

        if (! enum_exists($enum)) {
            return [];
        }

        $values = [];

        foreach ($enum::cases() as $case) {
            $values[] = $case instanceof BackedEnum ? (string) $case->value : $case->name;
        }

        return $values === [] ? [] : ['in:'.implode(',', $values)];
    }

    /**
     * The field names one call reads: a literal, or a list of them for
     * `has(['a', 'b'])`.
     *
     * @return list<string>
     */
    private static function fields(Node $node): array
    {
        if ($node instanceof String_) {
            return self::usable($node->value) ? [$node->value] : [];
        }

        if (! $node instanceof Array_) {
            // A name in a variable cannot be read statically, and inventing
            // one would be worse than the missing row.
            return [];
        }

        $fields = [];

        foreach ($node->items as $item) {
            if ($item->value instanceof String_ && self::usable($item->value->value)) {
                $fields[] = $item->value->value;
            }
        }

        return $fields;
    }

    /**
     * `input('items.*.sku')` describes an element of a list, and a read says
     * nothing about the list itself - not its name's rules, not that it is
     * required. `RuleTree` would build an array of objects out of one leaf,
     * which reads as a promise nothing here can make.
     */
    private static function usable(string $field): bool
    {
        return $field !== '' && ! str_contains($field, '*');
    }

    /**
     * The same field read twice - `input('page')` beside `integer('page')`,
     * or a default in one place and none in another. Every rule found is
     * kept, and the first example stands: later ones are alternatives, not
     * corrections.
     *
     * @param  array{rules: list<string>, example: mixed}|null  $existing
     * @param  list<string>  $rules
     * @return array{rules: list<string>, example: mixed}
     */
    private static function combine(?array $existing, array $rules, mixed $example): array
    {
        if ($existing === null) {
            return ['rules' => $rules, 'example' => $example];
        }

        return [
            'rules' => array_values(array_unique([...$existing['rules'], ...$rules])),
            'example' => $existing['example'] ?? $example,
        ];
    }

    /**
     * Whether the call is on the request at all.
     *
     * @param  array<string, true>  $variables
     */
    private static function isRequest(Node $node, array $variables): bool
    {
        if ($node instanceof Variable && is_string($node->name)) {
            return isset($variables[$node->name]);
        }

        return $node instanceof FuncCall
            && $node->name instanceof Name
            && $node->name->toLowerString() === 'request';
    }

    /**
     * The action's own parameters that are requests, by variable name.
     *
     * Typed rather than named: an action is free to call it `$r`, and a
     * `$collection->get('id')` must never be read as a query parameter.
     *
     * @return array<string, true>
     */
    private static function requestVariables(ClassMethod $action): array
    {
        $variables = [];

        foreach ($action->params as $parameter) {
            $type = $parameter->type;

            if ($type instanceof NullableType) {
                $type = $type->type;
            }

            if (! $type instanceof Name || ! $parameter->var instanceof Variable || ! is_string($parameter->var->name)) {
                continue;
            }

            // Fully qualified: Ast::parse runs NameResolver.
            $class = $type->toString();

            if (class_exists($class) && is_a($class, Request::class, true)) {
                $variables[$parameter->var->name] = true;
            }
        }

        return $variables;
    }
}
