<?php

declare(strict_types=1);

namespace Lusen\Support;

use Lusen\Ir\ApiSpec;
use Lusen\Ir\Endpoint;
use Lusen\Ir\Group;
use Lusen\Ir\Page;

/**
 * Structured data for the docs pages.
 *
 * Worth the effort for both goals at once: search engines use it to build
 * rich results, and retrieval models use it to work out what a page is
 * about without inferring from markup. `TechArticle` is the closest
 * schema.org type to an endpoint reference page.
 */
final class JsonLd
{
    public static function forSpec(ApiSpec $spec, string $docsUrl): string
    {
        return self::encode([
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $spec->title,
            'description' => $spec->description,
            'url' => self::site($docsUrl),
            'version' => $spec->version,
        ]);
    }

    /**
     * Prose pages are Articles rather than TechArticles: an introduction or a
     * use case is explanatory writing, and the distinction is what a search
     * engine uses to decide which query a page answers.
     */
    public static function forPage(Page $page, ApiSpec $spec, string $docsUrl): string
    {
        $url = self::base($docsUrl).'/pages/'.$page->slug();

        return self::encode([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $page->title,
            'description' => $page->summary(),
            'url' => $url,
            'isPartOf' => [
                '@type' => 'WebSite',
                'name' => $spec->title,
                'url' => self::site($docsUrl),
            ],
            'breadcrumb' => [
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_values(array_filter([
                    self::crumb(1, $spec->title, self::site($docsUrl)),
                    $page->section === null ? null : self::crumb(2, $page->section, $docsUrl),
                    self::crumb(3, $page->title, $url),
                ])),
            ],
        ]);
    }

    /**
     * A group page lists the operations on one resource, which is what
     * `CollectionPage` means. Each operation is named as a part so a consumer
     * learns what the page holds without fetching it.
     */
    public static function forGroup(Group $group, ApiSpec $spec, string $docsUrl): string
    {
        $url = self::base($docsUrl).'/groups/'.$group->slug();

        return self::encode([
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'headline' => $spec->groupTitle($group),
            'description' => Str::summarise($group->summary()),
            'url' => $url,
            'isPartOf' => [
                '@type' => 'WebSite',
                'name' => $spec->title,
                'url' => self::site($docsUrl),
            ],
            'breadcrumb' => [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    self::crumb(1, $spec->title, self::site($docsUrl)),
                    self::crumb(2, $spec->groupTitle($group), $url),
                ],
            ],
            'hasPart' => array_map(
                static fn (Endpoint $endpoint): array => [
                    '@type' => 'TechArticle',
                    'headline' => $endpoint->title(),
                    'url' => self::base($docsUrl).'/endpoints/'.$endpoint->slug(),
                ],
                $group->endpoints,
            ),
        ]);
    }

    public static function forEndpoint(Endpoint $endpoint, ApiSpec $spec, string $docsUrl): string
    {
        $url = self::base($docsUrl).'/endpoints/'.$endpoint->slug();
        $group = $spec->groupFor($endpoint);

        return self::encode([
            '@context' => 'https://schema.org',
            '@type' => 'TechArticle',
            'headline' => $endpoint->title(),
            'description' => Str::summarise($endpoint->description ?? $endpoint->title()),
            'url' => $url,
            'isPartOf' => [
                '@type' => 'WebSite',
                'name' => $spec->title,
                'url' => self::site($docsUrl),
            ],
            'breadcrumb' => [
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_values(array_filter([
                    self::crumb(1, $spec->title, self::site($docsUrl)),
                    // Looked up rather than rebuilt from the name: with two
                    // versions in play the name alone does not identify the
                    // group, and the crumb would point at a page that is not
                    // there.
                    $group === null ? null : self::crumb(
                        2,
                        $spec->groupTitle($group),
                        self::base($docsUrl).'/groups/'.$group->slug(),
                    ),
                    self::crumb(3, $endpoint->title(), $url),
                ])),
            ],
        ]);
    }

    /**
     * The documentation's own address, never the empty string.
     *
     * `Links::base()` is empty when the docs are served from the root of a
     * host, which is what path building wants - `''.'/assets/x'` is
     * `/assets/x`. As a value in structured data it is nothing at all, and
     * `"url": ""` is worse than saying nothing: it is a claim about the site
     * that no consumer can use.
     */
    /**
     * The prefix a page URL is built on: empty at a host's root, so the path
     * that follows it starts with its own slash.
     */
    private static function base(string $docsUrl): string
    {
        return rtrim($docsUrl, '/');
    }

    private static function site(string $docsUrl): string
    {
        return rtrim($docsUrl, '/') === '' ? '/' : rtrim($docsUrl, '/');
    }

    /**
     * @return array<string, mixed>
     */
    private static function crumb(int $position, string $name, string $item): array
    {
        return [
            '@type' => 'ListItem',
            'position' => $position,
            'name' => $name,
            'item' => $item,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function encode(array $data): string
    {
        $filtered = array_filter($data, static fn (mixed $v): bool => $v !== null);

        return json_encode(
            $filtered,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR,
        );
    }
}
