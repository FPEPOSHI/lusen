<?php

declare(strict_types=1);

namespace Lusen\Build;

use JsonException;

/**
 * What the last build wrote, so this one can take back what it no longer does.
 *
 * Output is addressed by slug, and a slug is derived: rename a group, retitle
 * an endpoint, change a route name, and the page moves. Nothing was ever
 * deleted, so the old page stayed beside the new one - served, crawled,
 * indexed, and answering the same question with older content. That is the one
 * failure this package is least able to afford, since a duplicate page
 * competing with its replacement is exactly what one page per endpoint exists
 * to prevent, and `llms.txt` and the sitemap stopped naming it, so nothing
 * pointed at it and nothing said it was stale.
 *
 * A build cannot simply sweep its output directory, though. The default is
 * `public/docs`, which is inside a directory the application owns; a run with
 * `--only=openapi` knows nothing about the HTML; and a reader may have dropped
 * a file in there. So this records what each surface wrote, and a build only
 * ever takes back paths it wrote itself, for the surfaces that ran. Anything
 * the manifest does not name is left alone.
 *
 * The file lives in the directory it describes, not in the build cache: the
 * cache is documented as safe to delete, and a manifest that disappears with
 * it would quietly stop pruning. Sorted and pretty-printed, because the open
 * question of whether a project commits its output has "yes" among its
 * answers.
 */
final class OutputManifest
{
    /**
     * Named for what it is and hidden, since it sits among files a web server
     * is serving.
     */
    public const FILE = '.lusen-manifest.json';

    private const FORMAT = 1;

    public function __construct(private readonly string $root) {}

    /**
     * Paths the last build wrote and this one did not.
     *
     * @param  array<string, list<string>>  $written  surface => the paths it wrote this time
     * @return list<string>
     */
    public function stale(array $written): array
    {
        $keep = [];

        foreach ($written as $paths) {
            foreach ($paths as $path) {
                $keep[$path] = true;
            }
        }

        $stale = [];

        foreach ($this->read() as $path => $surface) {
            // Only the surfaces that ran. A build with `--only=openapi` has
            // no opinion about the HTML, and must not conclude it is gone.
            if (! isset($written[$surface]) || isset($keep[$path])) {
                continue;
            }

            $stale[] = $path;
        }

        sort($stale);

        return $stale;
    }

    /**
     * @param  array<string, list<string>>  $written  surface => the paths it wrote this time
     */
    public function save(array $written): void
    {
        $entries = [];

        // A surface that did not run keeps what it wrote last time, or one
        // `--only` build would forget every other surface's output and the
        // next full build would find nothing to take back.
        foreach ($this->read() as $path => $surface) {
            if (! isset($written[$surface])) {
                $entries[$path] = $surface;
            }
        }

        foreach ($written as $surface => $paths) {
            foreach ($paths as $path) {
                $entries[$path] = $surface;
            }
        }

        ksort($entries);

        $json = json_encode(
            ['format' => self::FORMAT, 'files' => $entries],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        if ($json === false) {
            return;
        }

        if (! is_dir($this->root)) {
            mkdir($this->root, 0o755, true);
        }

        file_put_contents($this->path(), $json."\n");
    }

    public function path(): string
    {
        return rtrim($this->root, '/').'/'.self::FILE;
    }

    /**
     * @return array<string, string> path => the surface that wrote it
     */
    private function read(): array
    {
        if (! is_file($this->path())) {
            return [];
        }

        $contents = file_get_contents($this->path());

        if ($contents === false) {
            return [];
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            // A manifest nobody can read prunes nothing, which is the safe
            // direction: the build still writes, and the next one records
            // what it wrote.
            return [];
        }

        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT) {
            return [];
        }

        $files = $data['files'] ?? null;

        if (! is_array($files)) {
            return [];
        }

        $entries = [];

        foreach ($files as $path => $surface) {
            if (is_string($surface) && $surface !== '') {
                $entries[(string) $path] = $surface;
            }
        }

        return $entries;
    }
}
