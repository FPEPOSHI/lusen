<?php

declare(strict_types=1);

namespace Lusen\Console;

use Illuminate\Console\Command;
use Lusen\Build\BuildCache;
use Lusen\Build\OutputManifest;
use Lusen\Emit\Contracts\Emitter;
use Lusen\Emit\EmittedFile;
use Lusen\Emit\EmitterRegistry;
use Lusen\Ir\ApiSpec;
use Lusen\SpecBuilder;
use Lusen\Support\Writer;

final class BuildCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'lusen:build
        {--only=* : Emit only these surfaces, e.g. --only=openapi --only=llms}
        {--dry-run : Analyse and report without writing anything}
        {--path= : Override the output directory}
        {--fresh : Ignore the build cache and re-analyse everything}';

    /**
     * @var string
     */
    protected $description = 'Analyse this application\'s API routes and emit the documentation surfaces';

    public function handle(): int
    {
        $started = microtime(true);

        // Built fresh, then shared for the rest of this run. Fresh, because a
        // previous run in the same process must not hand back a cache built
        // from the config as it was then. Shared, because resolving twice
        // would give the pipeline one instance and the report another - and
        // the report would describe a build that never happened.
        app()->forgetInstance(BuildCache::class);

        $cache = app(BuildCache::class);
        app()->instance(BuildCache::class, $cache);

        // Re-analyse everything and keep the result. Switching the cache off
        // for the run used to leave the stale entries behind, so the next
        // ordinary build quietly handed back what --fresh had just replaced.
        if ($this->option('fresh')) {
            $cache->refresh();
        }

        $registry = app(EmitterRegistry::class);

        $spec = app(SpecBuilder::class)->build();
        $endpointCount = count($spec->endpoints());

        if ($endpointCount === 0) {
            $this->components->warn(
                'No routes matched. Check the `routes.include` patterns in config/lusen.php.',
            );

            return self::SUCCESS;
        }

        $this->components->info(sprintf(
            'Documented %d endpoint%s across %d group%s in %s.',
            $endpointCount,
            $endpointCount === 1 ? '' : 's',
            count($spec->groups),
            count($spec->groups) === 1 ? '' : 's',
            $this->elapsed($started),
        ));

        $this->reportCache($cache);

        foreach ($registry->missing() as $name) {
            $this->components->warn("No emitter registered for [{$name}] - skipping.");
        }

        $emitted = $this->collectFiles($spec, $this->selectEmitters($registry));

        if ($emitted === []) {
            $this->components->warn('No emitters enabled; nothing to write.');

            return self::SUCCESS;
        }

        $files = array_merge(...array_values($emitted));
        $written = $this->paths($emitted);

        // What the last build left behind: output is addressed by slug, and a
        // slug is derived, so renaming a group or a route used to leave the
        // old page beside the new one - still served, still indexed, still
        // answering the same question with older content.
        $manifest = new OutputManifest($this->outputPath());
        $stale = $this->pruning() ? $manifest->stale($written) : [];

        if ($this->option('dry-run')) {
            return $this->report($files, $stale);
        }

        return $this->write($files, $stale, $written, $manifest);
    }

    /**
     * @param  list<Emitter>  $emitters
     * @return array<string, list<EmittedFile>> surface => the files it emitted
     */
    private function collectFiles(ApiSpec $spec, array $emitters): array
    {
        $files = [];

        foreach ($emitters as $emitter) {
            // Kept per surface rather than flattened: the manifest records
            // which surface wrote what, so a `--only=openapi` build takes
            // back stale JSON without concluding the HTML is gone.
            $files[$emitter->name()] = $emitter->emit($spec);
        }

        return $files;
    }

    /**
     * @param  array<string, list<EmittedFile>>  $emitted
     * @return array<string, list<string>>
     */
    private function paths(array $emitted): array
    {
        return array_map(
            static fn (array $files): array => array_map(
                static fn (EmittedFile $file): string => $file->path,
                $files,
            ),
            $emitted,
        );
    }

    /**
     * The off switch, for two builds sharing one output directory: each would
     * otherwise take back the other's pages on every run.
     */
    private function pruning(): bool
    {
        return (bool) config('lusen.output.prune', true);
    }

    /**
     * @return list<Emitter>
     */
    private function selectEmitters(EmitterRegistry $registry): array
    {
        /** @var list<string> $only */
        $only = (array) $this->option('only');

        $emitters = $registry->enabled();

        if ($only === []) {
            return $emitters;
        }

        return array_values(array_filter(
            $emitters,
            static fn (Emitter $e): bool => in_array($e->name(), $only, true),
        ));
    }

    /**
     * @param  list<EmittedFile>  $files
     * @param  list<string>  $stale
     */
    private function report(array $files, array $stale): int
    {
        $rows = array_map(
            static fn (EmittedFile $f): array => [$f->path, number_format($f->bytes()).' B'],
            $files,
        );

        $this->table(['Would write', 'Size'], $rows);

        // A deletion is the one thing here nobody can undo by running the
        // command again, so a dry run has to name every file.
        if ($stale !== []) {
            $this->table(['Would remove'], array_map(static fn (string $path): array => [$path], $stale));
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<EmittedFile>  $files
     * @param  list<string>  $stale
     * @param  array<string, list<string>>  $written
     */
    private function write(array $files, array $stale, array $written, OutputManifest $manifest): int
    {
        $writer = new Writer($this->outputPath());
        $result = $writer->writeAll($files);
        $removed = 0;

        foreach ($stale as $path) {
            if ($writer->delete($path)) {
                $removed++;
            }
        }

        // After the writes, and only after them: a manifest recording a file
        // the build then failed to write would hand the next run a path it
        // believes it owns and would take back.
        $manifest->save($written);

        $this->components->info(sprintf(
            '%d file%s written, %d unchanged%s (%s) → %s',
            $result['written'],
            $result['written'] === 1 ? '' : 's',
            $result['skipped'],
            $removed === 0 ? '' : sprintf(', %d removed', $removed),
            $this->humanBytes($result['bytes']),
            $writer->root(),
        ));

        return self::SUCCESS;
    }

    /**
     * Says how much work was skipped, so the cache is visibly doing something
     * rather than being a silent behaviour that is hard to trust.
     */
    private function reportCache(BuildCache $cache): void
    {
        if (! $cache->isEnabled()) {
            return;
        }

        ['hits' => $hits, 'misses' => $misses] = $cache->stats();

        if ($hits === 0) {
            return;
        }

        $this->components->info(sprintf(
            '%d endpoint%s reused from cache, %d re-analysed.',
            $hits,
            $hits === 1 ? '' : 's',
            $misses,
        ));
    }

    private function elapsed(float $started): string
    {
        $seconds = microtime(true) - $started;

        return $seconds < 1
            ? round($seconds * 1000).'ms'
            : round($seconds, 2).'s';
    }

    private function outputPath(): string
    {
        $override = $this->option('path');

        if (is_string($override) && $override !== '') {
            return $override;
        }

        $configured = config('lusen.output.path', 'public/docs');

        $path = is_string($configured) ? $configured : 'public/docs';

        return str_starts_with($path, '/') ? $path : base_path($path);
    }

    private function humanBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / (1024 * 1024), 1).' MB';
    }
}
