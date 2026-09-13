<?php

declare(strict_types=1);

namespace Lusen;

use Lusen\Collect\PageCollector;
use Lusen\Collect\RouteCollector;
use Lusen\Extract\ExtractionPipeline;
use Lusen\Ir\ApiSpec;
use Lusen\Ir\ApiVersion;
use Lusen\Ir\Endpoint;
use Lusen\Ir\Enums\SchemaType;
use Lusen\Ir\Example;
use Lusen\Ir\Group;
use Lusen\Ir\Page;
use Lusen\Ir\Response;
use Lusen\Ir\Schema;
use Lusen\Ir\Section;
use Lusen\Pages\DefaultPages;
use Lusen\Pages\PageSections;
use Lusen\Support\Data;
use Lusen\Support\Versions;

/**
 * Collect, extract, group. Produces the ApiSpec every emitter reads.
 *
 * The only class that knows about more than one stage, and deliberately thin:
 * if logic wants to live here it almost always belongs in an extractor.
 */
final readonly class SpecBuilder
{
    /**
     * @param  array<string, mixed>  $config  the whole config/lusen.php array
     */
    public function __construct(
        private RouteCollector $collector,
        private ExtractionPipeline $pipeline,
        private array $config = [],
        private ?PageCollector $pages = null,
    ) {}

    public function build(): ApiSpec
    {
        $endpoints = array_map(
            $this->describeUnauthenticated(...),
            array_map(
                $this->describeThrottling(...),
                $this->pipeline->run($this->collector->collect()),
            ),
        );

        // After the pipeline, like the throttling headers below and for the
        // same reason: no extractor looking at one route can see the other
        // versions of it.
        $versions = Versions::catalogue($endpoints, $this->versionConfig());
        $endpoints = Versions::relate($endpoints, $versions);

        $spec = new ApiSpec(
            title: $this->string('title', 'API'),
            version: $this->string('version', '1.0.0'),
            groups: $this->group($endpoints, $versions),
            description: $this->description(),
            baseUrl: $this->nullableString('base_url'),
            servers: $this->servers(),
            versions: $versions,
        );

        // Two phases on purpose: the derived pages describe the endpoints, so
        // they can only be written once the reference half of the spec exists.
        return $spec->withSections($this->sections($spec));
    }

    /**
     * Authored pages first, then whichever standard pages the author did not
     * write. An authored page of the same id always wins.
     *
     * @return list<Section>
     */
    private function sections(ApiSpec $spec): array
    {
        return PageSections::build(
            spec: $spec,
            authored: $this->pages?->collect() ?? [],
            order: $this->sectionOrder(),
            generate: $this->generateDefaults(),
        );
    }

    /**
     * @return list<string>
     */
    private function sectionOrder(): array
    {
        $pages = $this->config['pages'] ?? [];

        if (! is_array($pages)) {
            return [DefaultPages::SECTION];
        }

        $order = $pages['sections'] ?? [];

        if (! is_array($order) || $order === []) {
            return [DefaultPages::SECTION];
        }

        return array_values(array_filter($order, static fn (mixed $v): bool => is_string($v)));
    }

    private function generateDefaults(): bool
    {
        $pages = $this->config['pages'] ?? [];

        if (! is_array($pages)) {
            return true;
        }

        return (bool) ($pages['generate'] ?? true);
    }

    /**
     * A 429 from a throttled route always carries Retry-After, and somebody
     * handling that error looks at the response, not at a prose page.
     *
     * Applied after extraction rather than inside it: the 429 itself usually
     * arrives from an attribute or a resource, which is later in the pipeline
     * than any extractor that knows about middleware.
     */
    private function describeThrottling(Endpoint $endpoint): Endpoint
    {
        if ($endpoint->rateLimit === null) {
            return $endpoint;
        }

        $responses = $endpoint->responses;
        $changed = false;

        foreach ($responses as $index => $response) {
            if ($response->status !== 429 || $response->headers !== []) {
                continue;
            }

            $responses[$index] = new Response(
                status: $response->status,
                description: $response->description,
                schema: $response->schema,
                examples: $response->examples,
                contentType: $response->contentType,
                headers: ['Retry-After' => new Schema(
                    type: SchemaType::Integer,
                    description: 'Seconds to wait before retrying.',
                )],
            );

            $changed = true;
        }

        return $changed ? $endpoint->withResponses($responses) : $endpoint;
    }

    /**
     * The 401 every credentialled route answers, unless the action documented
     * one itself. Evidence rather than convention: the middleware that makes
     * the endpoint authenticated is what sends it, and Laravel spells it
     * `{"message": "Unauthenticated."}`. Every credentialled operation used
     * to declare a security requirement and then document no way of failing
     * it.
     *
     * `responses.unauthenticated` carries the body to show, or `false` to
     * leave the status to the author.
     */
    private function describeUnauthenticated(Endpoint $endpoint): Endpoint
    {
        $body = Data::map($this->config, 'responses')['unauthenticated'] ?? ['message' => 'Unauthenticated.'];

        if ($body === false || ! is_array($body) || ! $endpoint->authenticated) {
            return $endpoint;
        }

        foreach ($endpoint->responses as $response) {
            if ($response->status === 401) {
                return $endpoint;
            }
        }

        $responses = [...$endpoint->responses, new Response(
            status: 401,
            schema: Schema::fromValue($body),
            examples: [new Example('Example', $body)],
        )];
        usort($responses, static fn (Response $a, Response $b): int => $a->status <=> $b->status);

        return $endpoint->withResponses($responses);
    }

    /**
     * `description` in the config is the landing text. A path to a Markdown
     * file, relative to the project root, reads that file, so the same
     * introduction can open the OpenAPI document and the site without being
     * kept twice.
     */
    private function description(): ?string
    {
        $written = $this->nullableString('description');

        if ($written === null || ! str_ends_with(strtolower($written), '.md')) {
            return $written;
        }

        $path = str_starts_with($written, '/') ? $written : base_path($written);

        if (! is_file($path)) {
            return $written;
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            return null;
        }

        // A page carries front matter for the site; the landing text does not.
        $contents = preg_replace('/\A---\R.*?\R---\R/s', '', $contents) ?? $contents;

        return trim($contents) ?: null;
    }

    /**
     * Endpoints carry a group name; groups are derived, not configured, so a
     * new controller shows up in the docs without anyone editing a file. The
     * group's description and order travel on its endpoints for the same
     * reason, and the first endpoint to state one speaks for the group.
     *
     * A versioned API groups by version first, newest version first, so a
     * reader meets the version they should be writing against before the one
     * they should be leaving. Endpoints outside any version — a health check
     * that has never moved — sort last, since they belong to no era.
     *
     * Below two versions nothing is scoped at all, so a single-version API
     * keeps exactly the group names and anchors it had before.
     *
     * Within a version, a group that states an order comes before one that
     * does not, and the rest stay alphabetical. Ordering is partial on
     * purpose: naming the three groups a reader should meet first should not
     * oblige anyone to number the other twenty.
     *
     * @param  list<Endpoint>  $endpoints
     * @param  list<ApiVersion>  $versions
     * @return list<Group>
     */
    private function group(array $endpoints, array $versions = []): array
    {
        $scoped = count($versions) > 1;
        $order = Versions::order($versions);
        $current = null;

        foreach ($versions as $version) {
            if ($version->current) {
                $current = $version->name;
            }
        }

        // The version a reader should write against comes first, whatever
        // number it carries: an author who pins `current` to v1 while v2 is a
        // preview does not want v2 opening the index.
        $rank = static fn (?string $version): array => [
            $version === null || $version === $current ? 0 : 1,
            $version === null ? PHP_INT_MAX : ($order[$version] ?? PHP_INT_MAX),
        ];

        /** @var array<string, array{version: string|null, name: string, order: int|null, description: string|null, endpoints: list<Endpoint>}> $buckets */
        $buckets = [];

        foreach ($endpoints as $endpoint) {
            $version = $scoped ? $endpoint->version : null;
            $name = $endpoint->group ?? 'General';

            $buckets[$version.'|'.$name] ??= ['version' => $version, 'name' => $name, 'order' => null, 'endpoints' => []];
            $buckets[$version.'|'.$name]['endpoints'][] = $endpoint;
            $buckets[$version.'|'.$name]['order'] ??= $endpoint->groupOrder;
        }

        uasort($buckets, static fn (array $a, array $b): int => [
            ...$rank($a['version']), $a['order'] ?? PHP_INT_MAX, $a['name'],
        ] <=> [
            ...$rank($b['version']), $b['order'] ?? PHP_INT_MAX, $b['name'],
        ]);

        return array_values(array_map(
            static fn (array $bucket): Group => new Group(
                name: $bucket['name'],
                endpoints: self::sequence($bucket['endpoints']),
                description: self::describe($bucket['endpoints']),
                version: $bucket['version'],
                order: $bucket['order'],
            ),
            $buckets,
        ));
    }

    /**
     * The description of a group assembled from more than one controller.
     *
     * The one most of the group carries, rather than whichever happened to
     * come first alphabetically. A group usually has a single controller
     * behind it and every endpoint says the same thing, so this only decides
     * anything where a route reaches across into another controller - and
     * there, the copy describing three of a group's four operations is the
     * copy that describes the group.
     *
     * @param  list<Endpoint>  $endpoints
     */
    private static function describe(array $endpoints): ?string
    {
        /** @var array<string, int> $counts */
        $counts = [];

        foreach ($endpoints as $endpoint) {
            if ($endpoint->groupDescription !== null) {
                $counts[$endpoint->groupDescription] = ($counts[$endpoint->groupDescription] ?? 0) + 1;
            }
        }

        if ($counts === []) {
            return null;
        }

        // Stable: an even split keeps the first one collection produced, so
        // the build stays deterministic.
        return (string) array_key_first(array_filter(
            $counts,
            static fn (int $count): bool => $count === max($counts),
        ));
    }

    /**
     * The order a group's operations are read in.
     *
     * Collection sorts by path so a build never depends on the order routes
     * happened to be registered in, which is the right default and the wrong
     * answer for a group whose operations are the steps of a sequence:
     * onboarding does not begin at the letter A. An operation that states its
     * place takes it; the rest keep the path order behind them.
     *
     * @param  list<Endpoint>  $endpoints
     * @return list<Endpoint>
     */
    private static function sequence(array $endpoints): array
    {
        usort($endpoints, static fn (Endpoint $a, Endpoint $b): int => ($a->order ?? PHP_INT_MAX) <=> ($b->order ?? PHP_INT_MAX));

        return $endpoints;
    }

    /**
     * @return array<string, mixed>
     */
    private function versionConfig(): array
    {
        return Data::map($this->config, 'versions');
    }

    /**
     * @return array<string, string>
     */
    private function servers(): array
    {
        $servers = $this->config['servers'] ?? [];

        if (! is_array($servers)) {
            return [];
        }

        /** @var array<string, string> $filtered */
        $filtered = array_filter(
            $servers,
            static fn (mixed $v): bool => is_string($v),
        );

        return $filtered;
    }

    private function string(string $key, string $default): string
    {
        $value = $this->config[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    private function nullableString(string $key): ?string
    {
        $value = $this->config[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
