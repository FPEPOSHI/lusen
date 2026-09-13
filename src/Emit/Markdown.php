<?php

declare(strict_types=1);

namespace Lusen\Emit;

use Lusen\Diff\Change;
use Lusen\Diff\SpecDiff;
use Lusen\Ir\ApiSpec;
use Lusen\Ir\ApiVersion;
use Lusen\Ir\Endpoint;
use Lusen\Ir\Enums\ParameterLocation;
use Lusen\Ir\Response;
use Lusen\Ir\Schema;
use Lusen\Support\Headings;
use Lusen\Support\Labels;
use Lusen\Support\SchemaFields;
use Lusen\Support\Snippets;

/**
 * Shared Markdown building blocks.
 *
 * Both the per-endpoint mirror and the llms-full.txt corpus render the same
 * content; only the framing differs. Keeping the blocks here means the two
 * surfaces cannot drift, which matters because a model may retrieve either
 * one and must learn the same thing from both.
 */
final class Markdown
{
    /**
     * A complete endpoint, self-contained by construction.
     *
     * `$level` shifts the heading depth so the same block can sit under a
     * group in the corpus or stand alone on its own page.
     *
     * `$successor` is the same operation in a newer version of the API. It is
     * passed in rather than looked up because these blocks only ever see one
     * endpoint, and it earns its place at the top of the page: somebody
     * reading `v1` needs to know `v2` exists before they finish copying the
     * example, not after they have shipped against it.
     *
     * @param  Endpoint|null  $successor  the newer edition of this operation
     * @param  string|null  $successorUrl  where that edition is documented
     * @param  list<Change>  $changes  what changed since the previous version
     * @param  string|null  $changedFrom  the version those changes are measured from
     * @return list<string>
     */
    public static function endpoint(
        Endpoint $endpoint,
        ?string $baseUrl,
        int $level = 3,
        bool $includeSummary = true,
        ?Endpoint $successor = null,
        ?string $successorUrl = null,
        array $changes = [],
        ?string $changedFrom = null,
    ): array {
        $h = str_repeat('#', $level);

        $lines = ["{$h} {$endpoint->method->value} {$endpoint->path()}", ''];

        if ($includeSummary && $endpoint->summary !== null) {
            $lines[] = $endpoint->summary;
            $lines[] = '';
        }

        if ($endpoint->description !== null) {
            // A description written with its own headings sits under the
            // operation, not beside it.
            $lines[] = Headings::demote($endpoint->description, $level + 1);
            $lines[] = '';
        }

        if ($endpoint->deprecated) {
            $lines[] = '**'.Labels::get('deprecated').'.**';
            $lines[] = '';
        }

        $lines = [...$lines, ...self::supersession($successor, $successorUrl)];
        $lines = [...$lines, ...self::changes($changes, $changedFrom, $endpoint->version)];

        // Repeated on every endpoint on purpose: a retrieved fragment must
        // not send the reader looking for an "authentication" section.
        if ($baseUrl !== null) {
            $lines[] = Labels::get('full_url').": `{$baseUrl}{$endpoint->path()}`";
            $lines[] = '';
        }

        if ($endpoint->version !== null) {
            $lines[] = Labels::get('api_version').": `{$endpoint->version}`.";
            $lines[] = '';
        }

        $lines[] = $endpoint->authenticated
            ? Labels::get('authentication_required', ['scheme' => $endpoint->securityScheme()?->phrase() ?? 'bearer token'])
            : Labels::get('authentication_not_required');
        $lines[] = '';

        foreach (ParameterLocation::cases() as $location) {
            $lines = [...$lines, ...self::parameterTable($endpoint, $location, $level + 1)];
        }

        $lines = [...$lines, ...self::requestExample($endpoint, $baseUrl, $level + 1)];

        return [...$lines, ...self::responses($endpoint, $level + 1)];
    }

    /**
     * @return list<string>
     */
    public static function parameterTable(Endpoint $endpoint, ParameterLocation $location, int $level = 4): array
    {
        $parameters = $endpoint->parametersIn($location);

        if ($parameters === []) {
            return [];
        }

        $lines = [
            str_repeat('#', $level).' '.Labels::get($location->value.'_parameters'),
            '',
            sprintf('| %s | %s | %s | %s |', Labels::get('name'), Labels::get('type'), Labels::get('required'), Labels::get('description')),
            '| --- | --- | --- | --- |',
        ];

        // The same walk the HTML table runs. Nested objects and arrays would
        // otherwise be a bare "object" - useless to somebody building the
        // request body - and having each surface do its own descent is how
        // the two came to disagree about it in the first place.
        foreach (SchemaFields::forParameters($parameters) as $row) {
            $lines[] = sprintf(
                '| `%s` | %s | %s | %s |',
                $row['name'],
                self::cell($row['type']),
                $row['required'] ? Labels::get('yes') : Labels::get('no'),
                self::cell($row['description']),
            );
        }

        $lines[] = '';

        return $lines;
    }

    /**
     * @return list<string>
     */
    public static function requestExample(Endpoint $endpoint, ?string $baseUrl, int $level = 4): array
    {
        return [
            str_repeat('#', $level).' '.Labels::get('example_request'),
            '',
            '```bash',
            Snippets::curl($endpoint, $baseUrl),
            '```',
            '',
        ];
    }

    /**
     * @return list<string>
     */
    public static function responses(Endpoint $endpoint, int $level = 4): array
    {
        if ($endpoint->responses === []) {
            return [];
        }

        $lines = [str_repeat('#', $level).' '.Labels::get('responses'), ''];

        foreach ($endpoint->responses as $response) {
            $lines[] = "**{$response->status}**".Labels::separator().$response->label();
            $lines[] = '';

            // The schema is the point of extracting responses at all; without
            // a field list it would only ever be visible in an example.
            $lines = [...$lines, ...self::schemaTable($response->schema)];
            $lines = [...$lines, ...self::examples($response)];
        }

        return $lines;
    }

    public static function heading(string $text, int $level): string
    {
        return str_repeat('#', $level).' '.$text;
    }

    /**
     * The versions this API serves, for the top of an index or a corpus.
     *
     * "Which version am I looking at" is the first question a versioned API
     * raises and the one a search engine or an assistant is asked before any
     * question about an operation, so it is answered before the reference
     * starts rather than inside it.
     *
     * @return list<string>
     */
    public static function versions(ApiSpec $spec, int $level = 2): array
    {
        if (! $spec->isVersioned()) {
            return [];
        }

        $lines = [self::heading(Labels::get('api_versions'), $level), '', sprintf('| %s | %s | %s |', Labels::get('version_word'), Labels::get('status'), Labels::get('endpoints')), '| --- | --- | --- |'];

        foreach ($spec->versions as $version) {
            $lines[] = sprintf(
                '| `%s` | %s | %d |',
                $version->name,
                self::cell(self::versionStatus($version)),
                count($spec->endpointsIn($version->name)),
            );
        }

        $current = $spec->currentVersion();

        $lines[] = '';

        if ($current !== null) {
            $lines[] = Labels::get('write_against', ['version' => $current->name]).' '.Labels::get('versions_note');
            $lines[] = '';
        }

        return $lines;
    }

    /**
     * What changed since the previous version of this operation.
     *
     * Passed in rather than derived here for the same reason the successor
     * is: these blocks see one endpoint and never the spec around it. It
     * earns a place beside the supersession line because the two answer
     * halves of one question - a reader on `v1` is told `v2` exists, and a
     * reader on `v2` is told what moved to get there.
     *
     * Breaking first: between two versions that grade is the migration.
     *
     * @param  list<Change>  $changes
     * @return list<string>
     */
    private static function changes(array $changes, ?string $from, ?string $to): array
    {
        if ($changes === [] || $from === null) {
            return [];
        }

        $lines = [Labels::get('changed_since', ['version' => $from]), ''];

        // The same table the page shows, for the same reason: a model
        // retrieving this file has to be able to answer "what do I change in
        // my request" without reassembling nine sentences into a comparison.
        $lines[] = sprintf('| %s | %s | %s |', Labels::get('what_changed'), $from, $to ?? '');
        $lines[] = '| --- | --- | --- |';

        foreach (SpecDiff::ordered($changes) as $change) {
            $lines[] = sprintf(
                '| %s | %s | %s |',
                self::cell($change->target ?? $change->detail),
                self::cell($change->before ?? '—'),
                self::cell($change->after ?? '—'),
            );
        }

        return [...$lines, ''];
    }

    private static function versionStatus(ApiVersion $version): string
    {
        if ($version->sunset !== null) {
            return Labels::status('deprecated').Labels::separator().Labels::get('retires', ['date' => $version->sunset]);
        }

        return Labels::status($version->status());
    }

    /**
     * Named rather than merely linked: a model that quotes this line should be
     * able to say what to call instead without following anything.
     *
     * @return list<string>
     */
    private static function supersession(?Endpoint $successor, ?string $url): array
    {
        if ($successor === null) {
            return [];
        }

        $call = "`{$successor->method->value} {$successor->path()}`";

        return [
            $url === null
                ? '**'.Labels::get('newer_version')."**: {$call}."
                : '**'.Labels::get('newer_version')."**: [{$call}]({$url}).",
            '',
        ];
    }

    /**
     * @return list<string>
     */
    private static function schemaTable(?Schema $schema): array
    {
        if ($schema === null || ! SchemaFields::hasFields($schema)) {
            return [];
        }

        $lines = [sprintf('| %s | %s | %s |', Labels::get('field'), Labels::get('type'), Labels::get('description')), '| --- | --- | --- |'];

        foreach (SchemaFields::flatten($schema) as $row) {
            $lines[] = sprintf(
                '| `%s` | %s | %s |',
                $row['name'],
                self::cell($row['type']),
                self::cell($row['description']),
            );
        }

        $lines[] = '';

        return $lines;
    }

    /**
     * @return list<string>
     */
    private static function examples(Response $response): array
    {
        $lines = [];

        foreach ($response->examples as $example) {
            $lines[] = '```json';
            $lines[] = $example->render();
            $lines[] = '```';
            $lines[] = '';
        }

        return $lines;
    }

    private static function cell(string $text): string
    {
        return str_replace(['|', "\n"], ['\\|', ' '], $text);
    }
}
