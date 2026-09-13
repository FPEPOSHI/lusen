<?php

declare(strict_types=1);

namespace Lusen\Support;

/**
 * The words the generated pages put around the documentation: "Responses",
 * "Example request", the separator between a status and its meaning.
 *
 * They were literals in every emitter and every view, so a site written in
 * one language rendered its chrome in another, between paragraphs the author
 * had written in their own. `ui.labels` in the config overrides any of them;
 * the defaults are the English the package always had, so nothing changes for
 * a site that sets none.
 *
 * Static for the same reason `ResourceReader` holds its models statically:
 * the emitters are pure and the views are static files, and threading a
 * dictionary through both would put a container concern in every signature.
 */
final class Labels
{
    /**
     * @var array<string, string>
     */
    private const DEFAULTS = [
        'separator' => ' — ',
        'responses' => 'Responses',
        'example_request' => 'Example request',
        'example_response' => 'Example response',
        'no_response_body' => 'No response body.',
        'path_parameters' => 'Path parameters',
        'query_parameters' => 'Query parameters',
        'body_parameters' => 'Body parameters',
        'header_parameters' => 'Header parameters',
        'name' => 'Name',
        'field' => 'Field',
        'type' => 'Type',
        'required' => 'Required',
        'description' => 'Description',
        'yes' => 'yes',
        'no' => 'no',
        'part_of' => 'Part of the :title documentation.',
        'version' => 'Version :version.',
        'version_word' => 'Version',
        'base_url' => 'Base URL',
        'full_url' => 'Full URL',
        'relative_to' => 'All endpoints are relative to `:url`.',
        'api_version' => 'API version',
        'api_versions' => 'API versions',
        'status' => 'Status',
        'endpoints' => 'Endpoints',
        'serves_versions' => 'This API serves :count versions:',
        'write_against' => 'Write new integrations against `:version`.',
        'versions_note' => 'Every endpoint below states the version it belongs to, and any endpoint with a newer edition links to it.',
        'changed_since' => 'Changed since `:version`:',
        'what_changed' => 'What changed',
        'newer_version' => 'A newer version of this operation exists',
        'operations' => 'Operations',
        'machine_readable' => 'Machine-readable',
        'authentication_required' => 'Authentication: required (:scheme).',
        'authentication_not_required' => 'Authentication: not required.',
        'deprecated' => 'Deprecated',
        'retires' => 'retires :date',
        'status_current' => 'current',
        'status_previous' => 'previous',
        'status_preview' => 'preview',
        'status_deprecated' => 'deprecated',
        'copy' => 'Copy',
        'previous' => 'Previous',
        'next' => 'Next',
        'on_this_page' => 'On this page',
        'this_page' => 'This page',
        'search' => 'Search the documentation',
        'search_placeholder' => 'Search…',
        'no_matches' => 'No matches.',
        'try_it' => 'Try it',
        'set_up_to_test' => 'Set up to test',
        'theme' => 'Theme',
    ];

    /**
     * @var array<string, string>
     */
    private static array $overrides = [];

    /**
     * @param  array<array-key, mixed>  $labels  key => text; anything else is ignored
     */
    public static function use(array $labels): void
    {
        self::$overrides = [];

        foreach ($labels as $key => $text) {
            if (is_string($key) && is_string($text)) {
                self::$overrides[$key] = $text;
            }
        }
    }

    public static function reset(): void
    {
        self::$overrides = [];
    }

    /**
     * @param  array<string, string|int>  $replace  `:name` placeholders and their values
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = self::$overrides[$key] ?? self::DEFAULTS[$key] ?? $key;

        foreach ($replace as $name => $value) {
            $text = str_replace(':'.$name, (string) $value, $text);
        }

        return $text;
    }

    public static function separator(): string
    {
        return self::get('separator');
    }

    /**
     * The word for a version's standing. The four Lusen derives have labels;
     * a word an author configured for a version is shown as written.
     */
    public static function status(string $status): string
    {
        return isset(self::DEFAULTS['status_'.$status]) ? self::get('status_'.$status) : $status;
    }
}
