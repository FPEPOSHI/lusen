<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Lusen\Emit\Contracts\Renderer;
use Lusen\Emit\HtmlEmitter;
use Lusen\Emit\MarkdownEmitter;
use Lusen\Ir\ApiSpec;
use Lusen\Ir\Page;
use Lusen\SpecBuilder;
use Lusen\Support\Links;
use Lusen\Tests\Fixtures\OnboardingController;
use Lusen\Tests\Fixtures\OrderController;
use Lusen\Tests\Fixtures\UserController;

/**
 * Real Blade, so the views themselves are under test - not just the emitter's
 * bookkeeping.
 */
function staticEmitter(): HtmlEmitter
{
    return new HtmlEmitter(
        app(Renderer::class),
        new Links('/docs', static: true, canonicalOrigin: 'https://example.com'),
    );
}

function staticSpec(): ApiSpec
{
    return app(SpecBuilder::class)->build();
}

beforeEach(function (): void {
    Route::get('api/users', [UserController::class, 'index'])->name('users.index');
    Route::middleware('auth:sanctum')->get('api/users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::post('api/orders', [OrderController::class, 'store'])->name('orders.store');
});

it('renders an endpoint page as complete html', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toStartWith('<!doctype html>')
        ->toContain('</html>')
        ->toContain('<h1')
        ->toContain('List users');
});

it('gives an endpoint page its own title, description and canonical', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('<title>List users — Test API</title>')
        ->toContain('<link rel="canonical" href="https://example.com/docs/endpoints/users-index.html">')
        ->toContain('name="description" content="A paginated list of every user."');
});

it('links the shared stylesheet instead of inlining it', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('<link rel="stylesheet" href="/docs/assets/lusen.css">')
        ->and($html)->not->toContain('<style>');
});

it('advertises the page markdown mirror in the head', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('type="text/markdown" href="/docs/endpoints/users-index.md"');
});

it('emits per-endpoint structured data with a breadcrumb', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('TechArticle')
        ->toContain('BreadcrumbList');
});

it('keeps a page self-contained: auth, url and a runnable example', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.show'), $spec);

    // Code is highlighted at build time, so the command is wrapped in spans
    // rather than appearing as a raw string.
    expect($html)->toContain('Requires authentication')
        ->toContain('Send a bearer token')
        ->toContain('Example request')
        ->toContain('<span class="tok-cmd">curl</span>')
        ->toContain('/api/users/1');
});

it('navigates between endpoint pages by file, not anchor', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('href="/docs/endpoints/users-show.html"')
        ->and($html)->not->toContain('href="#users-show"');
});

it('marks the current endpoint in the sidebar', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('aria-current="page"');
});

it('lists endpoints on the index rather than repeating their content', function (): void {
    // Repeating every endpoint would make the index duplicate content
    // competing with the pages meant to rank for those operations.
    $html = staticEmitter()->index(staticSpec());

    expect($html)->toContain('href="/docs/endpoints/users-index.html"')
        ->and($html)->not->toContain('Example request')
        ->and($html)->not->toContain('curl -X');
});

it('still renders full detail inline at runtime, where there is only one page', function (): void {
    $this->get('/docs')
        ->assertOk()
        ->assertSee('Example request')
        ->assertSee('href="#users-show"', escape: false);
});

it('documents a form-request body on its own static page', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('orders.store'), $spec);

    expect($html)->toContain('Body parameters')
        ->toContain('email')
        ->toContain('jane@example.com');
});

it('renders a group page with its description and its operations', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->group($spec->group('users'), $spec);

    expect($html)->toContain('Users</h1>')
        ->toContain('Create and read user accounts.')
        ->toContain('<link rel="canonical" href="https://example.com/docs/groups/users.html">')
        ->toContain('CollectionPage')
        ->toContain('href="/docs/endpoints/users-index.html"')
        ->toContain('href="/docs/endpoints/users-show.html"')
        ->toContain('1 of 2 operations require authentication.')
        // Listed, not repeated: the operations keep their own pages.
        ->and($html)->not->toContain('Example request');
});

it('renders a group description as markdown on the group page', function (): void {
    Route::post('api/onboarding/register', [OnboardingController::class, 'register'])->name('onboarding.register');

    $spec = staticSpec();
    $html = staticEmitter()->group($spec->group('onboarding'), $spec);

    expect($html)->toContain('<strong>The order matters:</strong>')
        ->toContain('<li>Register the company.</li>')
        // The asterisks and the digits belong to the source, not to the page.
        ->not->toContain('**The order matters:**');
});

it('puts only the lede under a group heading on the index', function (): void {
    Route::post('api/onboarding/register', [OnboardingController::class, 'register'])->name('onboarding.register');

    $index = staticEmitter()->index(staticSpec());

    expect($index)->toContain('Everything a new company does before its first invoice.')
        // The workflow is what the group page is for; repeating it here would
        // push the next group off the screen.
        ->not->toContain('<li>Register the company.</li>');
});

it('links the index heading and the sidebar to the group page', function (): void {
    $spec = staticSpec();
    $page = staticEmitter()->group($spec->group('users'), $spec);

    expect(staticEmitter()->index($spec))->toContain('href="/docs/groups/users.html"')
        ->and(preg_match('/<a href="\/docs\/groups\/users\.html"\s+aria-current="page"/', $page))->toBe(1);
});

it('reads a group page before its operations', function (): void {
    $spec = staticSpec();

    expect(staticEmitter()->group($spec->group('users'), $spec))
        ->toContain('rel="next"')
        ->toContain('href="/docs/endpoints/users-index.html"')
        ->and(staticEmitter()->endpoint($spec->endpoint('users.index'), $spec))
        ->toContain('rel="prev"')
        ->toContain('href="/docs/groups/users.html"');
});

it('produces a group page outline with no skipped heading levels', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->group($spec->group('users'), $spec);

    preg_match_all('/<h([1-6])[\s>]/', $html, $matches);
    $levels = array_map('intval', $matches[1]);

    expect($levels[0])->toBe(1);

    foreach ($levels as $index => $level) {
        if ($index > 0) {
            expect($level - $levels[$index - 1])->toBeLessThanOrEqual(1);
        }
    }
});

it('produces a document outline with no skipped heading levels', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('orders.store'), $spec);

    preg_match_all('/<h([1-6])[\s>]/', $html, $matches);
    $levels = array_map('intval', $matches[1]);

    expect($levels[0])->toBe(1);

    foreach ($levels as $index => $level) {
        if ($index > 0) {
            expect($level - $levels[$index - 1])->toBeLessThanOrEqual(1);
        }
    }
});

it('emits a page for every prose page', function (): void {
    $paths = array_map(fn ($f): string => $f->path, staticEmitter()->emit(staticSpec()));

    expect($paths)->toContain('pages/introduction.html')
        ->toContain('pages/authentication.html');
});

it('renders a prose page as html with its own title and canonical', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->page($spec->page('introduction'), $spec);

    expect($html)->toStartWith('<!doctype html>')
        ->toContain('<title>Introduction — Test API</title>')
        ->toContain('<link rel="canonical" href="https://example.com/docs/pages/introduction.html">')
        ->toContain('<h1');
});

it('renders markdown tables and code from a prose page', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->page($spec->page('introduction'), $spec);

    expect($html)->toContain('lusen-prose')
        ->toContain('<table>')
        ->toContain('<pre><code class="language-bash">');
});

it('gives a prose page an on-page table of contents', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->page($spec->page('introduction'), $spec);

    expect($html)->toContain('On this page')
        ->toContain('href="#at-a-glance"');
});

it('marks prose pages as Article rather than TechArticle', function (): void {
    $spec = staticSpec();

    expect(staticEmitter()->page($spec->page('introduction'), $spec))->toContain('"@type":"Article"')
        ->and(staticEmitter()->endpoint($spec->endpoint('users.index'), $spec))->toContain('TechArticle');
});

it('links prose pages from the sidebar above the endpoint groups', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->page($spec->page('introduction'), $spec);

    $prosePosition = strpos($html, '/docs/pages/introduction.html');
    $endpointPosition = strpos($html, '/docs/endpoints/users-index.html');

    expect($prosePosition)->toBeLessThan($endpointPosition);
});

it('carries previous and next links across prose and reference alike', function (): void {
    $spec = staticSpec();

    // The last prose page should point forward into the endpoint reference.
    $pages = $spec->pages();
    $last = end($pages);

    expect(staticEmitter()->page($last, $spec))->toContain('rel="next"')
        ->and(staticEmitter()->page($spec->page('introduction'), $spec))->toContain('rel="next"');
});

it('marks the current prose page in the sidebar', function (): void {
    $spec = staticSpec();

    expect(staticEmitter()->page($spec->page('introduction'), $spec))->toContain('aria-current="page"');
});

it('renders prose inline at runtime instead of linking to pages', function (): void {
    $this->get('/docs')
        ->assertOk()
        ->assertSee('At a glance')
        ->assertSee('id="page-introduction"', escape: false);
});

it('renders every configured snippet language', function (): void {
    config()->set('lusen.ui.snippets', ['curl', 'javascript']);
    $spec = staticSpec();

    expect(staticEmitter()->endpoint($spec->endpoint('users.index'), $spec))
        ->toContain('>cURL<')
        ->toContain('>JavaScript<')
        // Highlighted at build time, like the cURL block beside it: one
        // coloured example above a plain one reads as a bug in the docs.
        ->toContain('<span class="tok-lit">const</span> response')
        ->toContain('<span class="tok-cmd">fetch</span>');
});

it('does not claim content negotiation on a static page', function (): void {
    // Flat files cannot negotiate; the extension swap works in both modes.
    $html = staticEmitter()->index(staticSpec());

    expect($html)->not->toContain('Accept: text/markdown')
        ->and($html)->toContain('Markdown twin');
});

it('offers a theme toggle and applies a stored choice before paint', function (): void {
    // The head script is what prevents a flash of the wrong theme; assert on
    // it rather than on the selector, which the shipped script also mentions.
    $html = staticEmitter()->index(staticSpec());

    expect($html)->toContain("setAttribute('data-theme',t)")
        ->toContain('data-lusen-theme-label');
});

it('omits the theme toggle when dark mode is turned off', function (): void {
    config()->set('lusen.ui.dark_mode', false);

    expect(staticEmitter()->index(staticSpec()))->not->toContain("setAttribute('data-theme',t)");
});

it('renders a configured logo and favicon', function (): void {
    config()->set('lusen.ui.logo', 'https://example.com/logo.svg');
    config()->set('lusen.ui.favicon', 'https://example.com/icon.png');

    expect(staticEmitter()->index(staticSpec()))
        ->toContain('src="https://example.com/logo.svg"')
        ->toContain('<link rel="icon" href="https://example.com/icon.png">');
});

it('puts the logo beside the name, and says the name once', function (): void {
    config()->set('lusen.ui.logo', 'https://example.com/logo.svg');

    $html = staticEmitter()->index(staticSpec());

    // The alt used to be the title, printed again immediately underneath: two
    // stacked copies of the name to anybody whose image did not load, and the
    // same words twice to a screen reader.
    expect($html)->toContain('alt="" class="h-6 w-auto shrink-0"')
        ->not->toContain('alt="Test API"')
        ->and(substr_count($html, 'Test API</span>'))->toBe(1);
});

it('omits them when unset', function (): void {
    expect(staticEmitter()->index(staticSpec()))->not->toContain('rel="icon"');
});

it('renders the navigation once, reachable at every width', function (): void {
    // The sidebar used to be `hidden lg:block` with the search box inside it,
    // so a reader who arrived on a phone had no navigation and no search at
    // all - only the page they landed on.
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect(substr_count($html, 'id="navigation"'))->toBe(1)
        ->and($html)->toContain('href="#navigation"')
        ->and($html)->toContain('href="#navigation" data-lusen-menu');
});

it('anchors every section of an endpoint page', function (): void {
    // The anchors are a stability contract: #orders-store-responses is what a
    // search result deep-links to and what a model cites.
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('id="users-index-query-parameters"')
        ->toContain('id="users-index-example-request"')
        ->toContain('id="users-index-responses"');
});

it('puts the call beside the reference rather than under it', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('orders.store'), $spec);

    expect($html)->toContain('xl:grid-cols-[minmax(0,1fr)_30rem]')
        // The reference column comes first in the document, so the page still
        // reads method, parameters, example - the grid places the rest.
        ->and(strpos($html, 'Body parameters'))->toBeLessThan(strpos($html, 'Example request'));
});

it('tabs response bodies by status where there is more than one', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.show'), $spec);

    // Two documented statuses, so the script has something to tab between;
    // stacked and labelled without it. The label is the code alone - a tab
    // strip reading "200 OK" and "404 Not Found" spends its width on words
    // every reader already knows, and the phrase is still on the status table
    // directly above.
    expect($html)->toContain('<div class="lusen-snippets" data-lusen-tabs="response">')
        ->toContain('Example response')
        ->toContain('<span class="lusen-code-label">200</span>')
        ->toContain('<span class="lusen-code-label">404</span>')
        ->not->toContain('<span class="lusen-code-label">404 Not Found</span>');
});

it('offers the page markdown to a reader pasting it into a model', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('data-lusen-copy-page="/docs/endpoints/users-index.md"');
});

it('ships the request examples stacked, for the script to tab', function (): void {
    // Tabs are an enhancement: the HTML a model retrieves has every language
    // in it, and a reader without JavaScript sees them all, labelled.
    config()->set('lusen.ui.snippets', ['curl', 'javascript']);
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('<div class="lusen-snippets" data-lusen-tabs="snippet">')
        ->and(substr_count($html, 'lusen-code-body'))->toBeGreaterThan(1);
});

it('links a written page to its source when an edit url is configured', function (): void {
    config()->set('lusen.ui.edit_url', 'https://github.com/acme/api/edit/main/{path}');

    $written = new Page(
        id: 'webhooks',
        title: 'Webhooks',
        markdown: "## Signing\n\nBody.",
        sourceFile: 'resources/docs/guides/webhooks.md',
    );

    expect(staticEmitter()->page($written, staticSpec()))
        ->toContain('href="https://github.com/acme/api/edit/main/resources/docs/guides/webhooks.md"')
        ->toContain('Edit this page');
});

it('offers no edit link for a page nobody wrote', function (): void {
    // The introduction Lusen derives has no file behind it, and a link to a
    // file that does not exist is worse than no link.
    config()->set('lusen.ui.edit_url', 'https://github.com/acme/api/edit/main/{path}');

    $spec = staticSpec();

    expect($spec->page('introduction')->sourceFile)->toBeNull()
        ->and(staticEmitter()->page($spec->page('introduction'), $spec))->not->toContain('Edit this page');
});

it('offers none at all when no edit url is configured', function (): void {
    $written = new Page(id: 'webhooks', title: 'Webhooks', markdown: 'Body.', sourceFile: 'resources/docs/webhooks.md');

    expect(staticEmitter()->page($written, staticSpec()))->not->toContain('Edit this page');
});

it('offers a base url switcher when the api answers on more than one', function (): void {
    config()->set('lusen.servers', [
        'Production' => 'https://api.acme.test/',
        'Sandbox' => 'https://sandbox.test/',
    ]);

    $spec = staticSpec();

    expect(staticEmitter()->endpoint($spec->endpoint('users.index'), $spec))
        ->toContain('<select id="lusen-server" data-lusen-server hidden')
        // Trailing slashes are trimmed, or the rewrite would double them.
        ->toContain('<option value="https://api.acme.test">Production</option>')
        ->toContain('<option value="https://sandbox.test">Sandbox</option>')
        // Not the build's own origin. It is where the docs were made, not
        // where the API answers, and the script rewrites examples from the
        // first option - so offering localhost there both put it back on
        // every page and pointed the playground at somebody's laptop.
        ->not->toContain('https://api.test/');
});

it('prints the server the API answers on, not the origin the docs were built on', function (): void {
    config()->set('lusen.servers', ['Production' => 'https://api.acme.test']);

    $html = staticEmitter()->endpoint(staticSpec()->endpoint('users.index'), staticSpec());

    // The Markdown twin already said this; a page and its mirror cannot
    // disagree about where the call goes.
    expect($html)->toContain('https://api.acme.test')
        ->not->toContain('https://api.test/')
        // One server is nothing to switch between.
        ->and($html)->not->toContain('id="lusen-server"');
});

it('omits the switcher when there is only one base url', function (): void {
    $spec = staticSpec();

    expect(staticEmitter()->endpoint($spec->endpoint('users.index'), $spec))->not->toContain('id="lusen-server"');
});

it('offers no way to send a request until a site turns it on', function (): void {
    $spec = staticSpec();

    expect(staticEmitter()->endpoint($spec->endpoint('users.index'), $spec))
        ->not->toContain('data-lusen-request');
});

it('carries the request as data when try it is on', function (): void {
    config()->set('lusen.try_it', ['enabled' => true, 'methods' => ['GET']]);

    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('<script type="application/json" data-lusen-request>')
        ->toContain('"method":"GET"')
        ->toContain('window.lusenTryIt');
});

it('withholds it from a method the site did not allow', function (): void {
    // GET only by default: a Send button beside a write, on a page whose base
    // URL is production, is a mistake waiting for a distracted reader.
    config()->set('lusen.try_it', ['enabled' => true, 'methods' => ['GET']]);

    $spec = staticSpec();

    expect(staticEmitter()->endpoint($spec->endpoint('orders.store'), $spec))
        ->not->toContain('data-lusen-request');
});

it('links the script instead of inlining it into every page', function (): void {
    // It carries the playground now; inlining would repeat tens of kilobytes
    // once per endpoint.
    $spec = staticSpec();

    expect(staticEmitter()->endpoint($spec->endpoint('users.index'), $spec))
        ->toContain('<script src="/docs/assets/lusen.js" defer></script>');
});

it('puts the credential setup on the page that explains credentials', function (): void {
    config()->set('lusen.try_it', ['enabled' => true, 'methods' => ['GET']]);

    $spec = staticSpec();

    expect(staticEmitter()->page($spec->page('authentication'), $spec))
        ->toContain('Set up to test')
        ->toContain('data-lusen-auth-input="Authorization"')
        // HTML only: the Markdown twin has no form to offer, so it says
        // nothing about one.
        ->and(staticEmitter()->page($spec->page('introduction'), $spec))->not->toContain('Set up to test');
});

it('offers no credential setup when try it is off', function (): void {
    $spec = staticSpec();

    expect(staticEmitter()->page($spec->page('authentication'), $spec))->not->toContain('Set up to test');
});

it('asks for nothing on an api with no authenticated endpoint', function (): void {
    config()->set('lusen.try_it', ['enabled' => true, 'methods' => ['GET']]);
    config()->set('lusen.routes.include', ['api/documented*']);

    $spec = staticSpec();

    expect($spec->page('authentication'))->toBeNull();
});

it('offers to hand a page to an assistant, with the question written', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('Ask ChatGPT')
        ->toContain('Ask Claude')
        // The prompt names the Markdown twin at its absolute address, because
        // that is the file a model can actually fetch.
        ->toContain(rawurlencode('https://example.com/docs/endpoints/users-index.md'));
});

it('points an assistant at the whole corpus from the index', function (): void {
    expect(staticEmitter()->index(staticSpec()))
        ->toContain('Ask ChatGPT about this API')
        ->toContain(rawurlencode('https://example.com/docs/llms-full.txt'));
});

it('says nothing about assistants when the docs have no absolute address', function (): void {
    // Without a canonical origin the prompt could only name a relative path,
    // which is no use to something that has to fetch it.
    $emitter = new HtmlEmitter(app(Renderer::class), new Links('/docs', static: true));

    expect($emitter->endpoint(staticSpec()->endpoint('users.index'), staticSpec()))->not->toContain('Ask ChatGPT');
});

it('lets a site choose its own assistants and its own question', function (): void {
    config()->set('lusen.ui.ask_ai', [
        'providers' => ['Perplexity' => 'https://www.perplexity.ai/search?q={prompt}'],
        'prompt' => 'Summarise {url} for me.',
    ]);

    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('Ask Perplexity')
        ->toContain('perplexity.ai/search?q='.rawurlencode('Summarise https://example.com/docs/endpoints/users-index.md for me.'))
        ->and($html)->not->toContain('Ask ChatGPT');
});

it('shows nothing about the product until a site configures it', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->not->toContain('data-lusen-banner')
        ->not->toContain('bg-indigo-600 px-3 py-2');
});

it('puts an announcement above everything on the page', function (): void {
    config()->set('lusen.product.banner', [
        'text' => 'v2 is live.',
        'label' => 'See what changed',
        'url' => 'https://acme.example/blog/v2',
    ]);

    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    expect($html)->toContain('data-lusen-banner')
        ->toContain('v2 is live.')
        ->toContain('https://acme.example/blog/v2')
        // Above the skip link, so a reader scrolling past it once does not
        // meet it again halfway down.
        ->and(strpos($html, 'data-lusen-banner'))->toBeLessThan(strpos($html, 'Skip to content'));
});

it('offers the call to action where a reader finishes, and nowhere else', function (): void {
    config()->set('lusen.product.action', [
        'label' => 'Get an API key',
        'url' => 'https://acme.example/register',
        'note' => 'Free while you are building.',
    ]);

    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    // Once, under the pager. Not in the sidebar: that column is how a reader
    // gets between pages, and a coloured button in it competes with the
    // navigation on every screen of every page.
    expect(substr_count($html, 'https://acme.example/register'))->toBe(1)
        ->and($html)->toContain('Free while you are building.')
        ->and(strpos($html, 'https://acme.example/register'))->toBeGreaterThan(strpos($html, 'aria-label="Pagination"'));
});

it('links back to the site the docs belong to', function (): void {
    config()->set('lusen.product.url', 'https://www.acme.example');

    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    // Labelled with the host, which says where it goes.
    expect(substr_count($html, 'https://www.acme.example'))->toBe(2)
        ->and($html)->toContain('acme.example');
});

it('keeps all of it out of what a model retrieves', function (): void {
    config()->set('lusen.product', [
        'name' => 'Acme',
        'url' => 'https://acme.example',
        'banner' => ['text' => 'v2 is live.'],
        'action' => ['label' => 'Get an API key', 'url' => 'https://acme.example/register'],
    ]);

    $spec = staticSpec();
    $files = (new MarkdownEmitter(new Links('/docs', static: true, canonicalOrigin: 'https://example.com')))->emit($spec);
    $markdown = implode("\n", array_map(static fn ($file): string => $file->contents, $files));

    // llms.txt and the Markdown mirrors exist so a model can learn how the API
    // works. A call to action retrieved as though it were part of the
    // reference is noise in somebody's context window at best.
    expect($markdown)->not->toContain('Get an API key')
        ->not->toContain('v2 is live.')
        ->not->toContain('acme.example/register');
});

it('reads the host and the path as two things in one url', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    // The host says which environment the call goes to and is the same on
    // every page; the path is what this page is about. Nothing between the
    // spans, because a newline in the markup is a space in the middle of a
    // URL, and it stays one <code> so it copies as one URL.
    expect($html)->toContain(
        '<code class="font-mono"><span class="text-slate-500 dark:text-slate-400">https://api.test</span>'
        .'<span class="font-semibold text-slate-700 dark:text-slate-300">/api/users</span></code>',
    );
});

it('offers to copy the full url, once the script can', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('users.index'), $spec);

    // Hidden until JavaScript reveals it: a copy button that cannot copy is
    // worse than none. It sits immediately after the <code> it copies, which
    // is how the script finds the live URL rather than a stale attribute.
    expect($html)->toContain('</code>')
        ->toContain('<button type="button" data-lusen-copy-url hidden')
        ->and(strpos($html, 'data-lusen-copy-url'))->toBeGreaterThan(strpos($html, 'Full URL:'));
});

it('documents what goes inside a nested request body, not just its type', function (): void {
    $spec = staticSpec();
    $html = staticEmitter()->endpoint($spec->endpoint('orders.store'), $spec);

    // "items — array" is not documentation: somebody building the request has
    // to know what goes in it. The Markdown mirror already said this; the
    // HTML stopped at the top level, so the two disagreed.
    //
    // The parent is muted and the leaf is not, with nothing between them, so
    // the whole path is still one string to search for and to copy - and the
    // column keeps the aligned left edge that makes it scannable.
    expect($html)->toContain(
        '<span class="text-slate-500 dark:text-slate-400">items[].</span>'
        .'<span class="text-slate-900 dark:text-white">product_id</span>',
    )
        // Scoped to the cell: pl-3 is the contents list and the search box,
        // and asserting on it page-wide would pass for the wrong reason.
        ->and($html)->not->toContain('font-mono pl-')
        // And what its author wrote about it, which is the half of the row
        // that a type cannot supply.
        ->and($html)->toContain('The catalogue id, not the SKU.');
});
