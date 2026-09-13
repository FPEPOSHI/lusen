<?php

declare(strict_types=1);

namespace Lusen\Ir;

use Lusen\Support\Data;

final readonly class Response
{
    /**
     * @param  list<Example>  $examples
     * @param  array<string, Schema>  $headers  response headers, by name
     */
    public function __construct(
        public int $status,
        public ?string $description = null,
        public ?Schema $schema = null,
        public array $examples = [],
        public string $contentType = 'application/json',
        public array $headers = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $schema = Data::nullableMap($data, 'schema');

        return new self(
            status: Data::int($data, 'status', 200),
            description: Data::nullableString($data, 'description'),
            schema: $schema === null ? null : Schema::fromArray($schema),
            examples: array_map(
                static fn (array $example): Example => Example::fromArray($example),
                Data::maps($data, 'examples'),
            ),
            contentType: Data::string($data, 'contentType', 'application/json'),
            headers: array_map(
                static fn (array $header): Schema => Schema::fromArray($header),
                Data::mapOfMaps($data, 'headers'),
            ),
        );
    }

    /**
     * A list of responses with another word on one status folded in.
     *
     * An attribute is the last word on what it says and silent on what it
     * does not. One that names a type or an example describes the body and
     * takes the place of the response it found; one that carries only a
     * description keeps the body the docblock or the resource already gave
     * that status, because a sentence about a 200 is not a claim that the 200
     * has no body. Read as the latter, `#[Response(status: 200, description:
     * 'Refused when...')]` deleted the success shape of every endpoint that
     * documented its refusals that way.
     *
     * @param  list<self>  $responses
     * @return list<self>
     */
    public static function merge(array $responses, self $incoming, bool $declaresBody): array
    {
        foreach ($responses as $index => $existing) {
            if ($existing->status === $incoming->status) {
                $responses[$index] = $existing->overriddenBy($incoming, $declaresBody);

                return $responses;
            }
        }

        $responses[] = $incoming;

        return $responses;
    }

    /**
     * Two bodies of different media types cannot both be held, so a JSON body
     * already documented is kept over a binary one arriving after it: the
     * JSON body is the one the field tables and the examples are built from.
     */
    public function overriddenBy(self $incoming, bool $declaresBody): self
    {
        $description = $incoming->description ?? $this->description;

        $keepBody = ! $declaresBody
            || ($this->schema !== null
                && $this->contentType === 'application/json'
                && $incoming->contentType !== 'application/json');

        if ($keepBody) {
            return new self(
                status: $this->status,
                description: $description,
                schema: $this->schema,
                examples: $this->examples,
                contentType: $this->contentType,
                headers: $this->headers,
            );
        }

        return new self(
            status: $incoming->status,
            description: $description,
            schema: $incoming->schema,
            examples: $incoming->examples,
            contentType: $incoming->contentType,
            headers: $this->headers === [] ? $incoming->headers : $this->headers,
        );
    }

    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * Falls back to the standard reason phrase so no response ever renders
     * without a label - agents and crawlers both need the status explained.
     */
    public function label(): string
    {
        if ($this->description !== null && $this->description !== '') {
            return $this->description;
        }

        return $this->reasonPhrase();
    }

    /**
     * The status code's standard meaning, ignoring this endpoint's own wording.
     *
     * A cross-API error reference needs the general meaning: one endpoint
     * describing 404 as "no customer with that id" is true there and wrong as
     * a statement about the status.
     */
    public function reasonPhrase(): string
    {
        return match ($this->status) {
            200 => 'OK',
            201 => 'Created',
            202 => 'Accepted',
            204 => 'No Content',
            301 => 'Moved Permanently',
            302 => 'Found',
            304 => 'Not Modified',
            400 => 'Bad Request',
            401 => 'Unauthenticated',
            403 => 'Forbidden',
            404 => 'Not Found',
            405 => 'Method Not Allowed',
            409 => 'Conflict',
            422 => 'Unprocessable Entity',
            429 => 'Too Many Requests',
            500 => 'Server Error',
            503 => 'Service Unavailable',
            default => 'Response',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'status' => $this->status,
            'description' => $this->description,
            'schema' => $this->schema?->toArray(),
            'examples' => $this->examples === []
                ? null
                : array_map(static fn (Example $e): array => $e->toArray(), $this->examples),
            'contentType' => $this->contentType,
            'headers' => $this->headers === []
                ? null
                : array_map(static fn (Schema $h): array => $h->toArray(), $this->headers),
        ], static fn (mixed $v): bool => $v !== null);
    }
}
