<?php

declare(strict_types=1);

use Lusen\Build\OutputManifest;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/lusen-manifest-'.bin2hex(random_bytes(4));
});

afterEach(function (): void {
    if (is_dir($this->root)) {
        exec('rm -rf '.escapeshellarg($this->root));
    }
});

it('finds nothing stale on the first build', function (): void {
    // Nothing recorded is nothing this package can prove it wrote, and a
    // build that swept what it found would be one config mistake away from
    // deleting an application's public directory.
    expect((new OutputManifest($this->root))->stale(['html' => ['index.html']]))->toBe([]);
});

it('names the page a surface stopped writing', function (): void {
    $manifest = new OutputManifest($this->root);
    $manifest->save(['html' => ['index.html', 'endpoints/orders-index.html']]);

    expect($manifest->stale(['html' => ['index.html', 'endpoints/orders.html']]))
        ->toBe(['endpoints/orders-index.html']);
});

it('leaves alone what a surface that did not run wrote', function (): void {
    $manifest = new OutputManifest($this->root);
    $manifest->save(['html' => ['index.html'], 'openapi' => ['openapi.json']]);

    // `--only=openapi` has no opinion about the HTML.
    expect($manifest->stale(['openapi' => ['openapi.json']]))->toBe([]);
});

it('keeps the other surfaces on record when only one of them ran', function (): void {
    $manifest = new OutputManifest($this->root);
    $manifest->save(['html' => ['index.html'], 'openapi' => ['openapi.json']]);

    // Otherwise one --only build forgets every other surface, and the next
    // full build has nothing to compare against.
    $manifest->save(['openapi' => ['openapi.json']]);

    expect($manifest->stale(['html' => []]))->toBe(['index.html']);
});

it('prunes nothing when the manifest cannot be read', function (): void {
    mkdir($this->root, 0o755, true);
    file_put_contents($this->root.'/'.OutputManifest::FILE, '{ not json');

    // The safe direction: the build still writes, and records what it wrote.
    expect((new OutputManifest($this->root))->stale(['html' => []]))->toBe([]);
});

it('writes a file that reads in a diff', function (): void {
    (new OutputManifest($this->root))->save(['openapi' => ['openapi.json'], 'html' => ['index.html']]);

    $contents = (string) file_get_contents($this->root.'/'.OutputManifest::FILE);

    // Sorted and pretty-printed: whether a project commits its output is an
    // open question with "yes" among its answers.
    expect($contents)->toContain('"index.html": "html"')
        ->and(strpos($contents, 'index.html'))->toBeLessThan((int) strpos($contents, 'openapi.json'))
        ->and($contents)->not->toContain('\/');
});
