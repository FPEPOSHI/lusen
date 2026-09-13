<?php

declare(strict_types=1);

namespace Lusen\Diff;

/**
 * One difference between two builds of the same API.
 *
 * `kind` is the stable, machine-readable handle - a script filtering for
 * `parameter.required` must keep working when the sentence in `detail` is
 * reworded. `detail` is the sentence a person reads, and it names the thing
 * that changed rather than describing the category it fell into.
 *
 * `target`, `before` and `after` are the same change taken apart: what it
 * happened to, and how that thing reads on each side. A page can then put the
 * two editions of a field beside each other, which is the question a reader
 * migrating actually has - nine sentences saying "no longer accepts the body
 * parameter x" are nine things to hold in your head, and the same nine rows
 * are a column to run your eye down. The sentence stays: it is what the
 * console prints and what a one-line summary quotes.
 *
 * A null side means the thing was not there: absent before, or gone after.
 */
final readonly class Change
{
    public function __construct(
        public Severity $severity,
        public string $kind,
        public string $subject,
        public string $detail,
        public ?string $target = null,
        public ?string $before = null,
        public ?string $after = null,
    ) {}

    /**
     * The same change, taken apart into the thing and its two sides.
     *
     * Separate from the factories so a call site reads as the sentence first
     * and the row second, and so a change with no meaningful pair - an
     * endpoint that is simply gone - can leave it off.
     */
    public function between(string $target, ?string $before = null, ?string $after = null): self
    {
        return new self($this->severity, $this->kind, $this->subject, $this->detail, $target, $before, $after);
    }

    public static function breaking(string $kind, string $subject, string $detail): self
    {
        return new self(Severity::Breaking, $kind, $subject, $detail);
    }

    public static function additive(string $kind, string $subject, string $detail): self
    {
        return new self(Severity::Additive, $kind, $subject, $detail);
    }

    public static function notice(string $kind, string $subject, string $detail): self
    {
        return new self(Severity::Notice, $kind, $subject, $detail);
    }

    public function isBreaking(): bool
    {
        return $this->severity === Severity::Breaking;
    }

    /**
     * @return array{severity: string, kind: string, subject: string, detail: string, target?: string, before?: string, after?: string}
     */
    public function toArray(): array
    {
        $row = array_filter([
            'target' => $this->target,
            'before' => $this->before,
            'after' => $this->after,
        ], static fn (?string $value): bool => $value !== null);

        return [
            'severity' => $this->severity->value,
            'kind' => $this->kind,
            'subject' => $this->subject,
            'detail' => $this->detail,
            ...$row,
        ];
    }
}
