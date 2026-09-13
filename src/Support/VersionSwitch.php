<?php

declare(strict_types=1);

namespace Lusen\Support;

use Lusen\Ir\ApiSpec;
use Lusen\Ir\Endpoint;
use Lusen\Ir\Group;

/**
 * The version switcher in the sidebar: which versions there are, and where
 * each one leads from the page being read.
 *
 * An API serving two versions puts both in one sidebar, under a heading each.
 * That is right with JavaScript off and right for a crawler - every operation
 * in the API is one document away - but a reader integrating against `v1` is
 * scrolling past an edition of the API they are not using, twice the list they
 * need, and the headings are the only thing telling them which half is theirs.
 * The switcher scopes the sidebar to one version and leaves the other reachable
 * rather than removed.
 *
 * Switching is a navigation, not a filter, because scoping alone would leave
 * the sidebar saying `v2` over a `v1` page. Each option therefore carries where
 * it leads from here: the same operation in that version, paired on
 * `Versions::operationKey()` - method plus the version-free path, the pairing
 * supersession already uses, so the switcher and the "a newer version exists"
 * banner can never disagree about which two endpoints are the same operation.
 * Failing that, the same group; failing that, that version's first group. A
 * prose page belongs to no version and leads nowhere, so choosing there scopes
 * the sidebar and stays put.
 *
 * Pure, like every other `Support` class: a spec and a `Links` in, a list out,
 * nothing read from the container or the filesystem, all of it provable in
 * tests/Unit.
 */
final readonly class VersionSwitch
{
    /**
     * @param  list<array{name: string, label: string, href: string|null, selected: bool}>  $options
     * @param  string|null  $selected  the version the page being read belongs to, or the one to start scoped to
     * @param  bool  $bound  whether that version is the page's own, rather than a preference
     */
    private function __construct(
        public array $options,
        public ?string $selected,
        public bool $bound,
    ) {}

    /**
     * @param  string|null  $current  the page being read, as the navigation names it: `endpoint:{id}`, `group:{slug}`, `page:{id}`
     */
    public static function for(ApiSpec $spec, Links $links, ?string $current = null): self
    {
        if (! $spec->isVersioned()) {
            return new self([], null, false);
        }

        $here = self::versionOf($spec, $current);
        $selected = $here ?? $spec->currentVersion()->name ?? $spec->versions[0]->name;
        $options = [];

        foreach ($spec->versions as $version) {
            $options[] = [
                'name' => $version->name,
                'label' => $version->label(),
                'href' => $version->name === $here
                    ? null
                    : self::destination($spec, $links, $current, $version->name),
                'selected' => $version->name === $selected,
            ];
        }

        return new self($options, $selected, $here !== null);
    }

    /**
     * The version the page being read belongs to, if it belongs to one.
     */
    private static function versionOf(ApiSpec $spec, ?string $current): ?string
    {
        return self::endpointOf($spec, $current)->version
            ?? self::groupOf($spec, $current)?->version;
    }

    /**
     * Where choosing `$version` leads from the page being read.
     */
    private static function destination(ApiSpec $spec, Links $links, ?string $current, string $version): ?string
    {
        $endpoint = self::endpointOf($spec, $current);

        if ($endpoint !== null) {
            $twin = self::twin($spec, $endpoint, $version);

            if ($twin !== null) {
                return $links->endpoint($twin);
            }
        }

        $group = $endpoint === null ? self::groupOf($spec, $current) : $spec->groupFor($endpoint);

        if ($group === null) {
            // The index and the prose pages belong to no version: there is
            // nowhere better to be, so the choice only scopes the sidebar.
            return null;
        }

        $counterpart = self::sameGroup($spec, $group, $version) ?? self::firstGroup($spec, $version);

        return $counterpart === null ? null : $links->group($counterpart);
    }

    /**
     * The same operation in another version.
     */
    private static function twin(ApiSpec $spec, Endpoint $endpoint, string $version): ?Endpoint
    {
        $key = Versions::operationKey($endpoint);

        foreach ($spec->endpointsIn($version) as $candidate) {
            if (Versions::operationKey($candidate) === $key) {
                return $candidate;
            }
        }

        return null;
    }

    private static function sameGroup(ApiSpec $spec, Group $group, string $version): ?Group
    {
        foreach ($spec->groups as $candidate) {
            if ($candidate->version === $version && $candidate->name === $group->name) {
                return $candidate;
            }
        }

        return null;
    }

    private static function firstGroup(ApiSpec $spec, string $version): ?Group
    {
        foreach ($spec->groups as $candidate) {
            if ($candidate->version === $version) {
                return $candidate;
            }
        }

        return null;
    }

    private static function endpointOf(ApiSpec $spec, ?string $current): ?Endpoint
    {
        return $current !== null && str_starts_with($current, 'endpoint:')
            ? $spec->endpoint(substr($current, 9))
            : null;
    }

    private static function groupOf(ApiSpec $spec, ?string $current): ?Group
    {
        return $current !== null && str_starts_with($current, 'group:')
            ? $spec->group(substr($current, 6))
            : null;
    }
}
