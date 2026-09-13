{{--
    The whole navigation: identity, search, prose sections, endpoint groups.

    Rendered exactly once per page and moved by CSS - a left column on wide
    screens, the end of the document on narrow ones. Rendering it twice would
    duplicate thirty links in every page's bytes and give two elements the same
    ids, and a reader on a phone would still be looking at whichever copy the
    script happened to find first.
--}}
<nav id="navigation" aria-label="Documentation">
    @php($navSite = \Lusen\Support\Product::site(config('lusen.product')))

    {{-- Identity, in one block and in the order a reader needs it: where they
         are in the wider product, which documentation this is, and which
         version of it. The way out goes above the title rather than under the
         version, where it interrupted the name and the number that belong
         together - and where "Acme" under "Acme Commerce API" read as a
         duplicate rather than as a way back. --}}
    @if ($navSite)
        <a href="{{ $navSite['url'] }}" class="-ml-1 mb-1 inline-flex items-center gap-1 text-xs text-slate-500 hover:text-slate-900 dark:hover:text-white">
            <svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M15 6l-6 6 6 6" />
            </svg>
            {{ $navSite['name'] }}
        </a>
    @endif

    {{-- The API's name leads the sidebar. It is the one thing on the page that
         says which documentation this is, so it belongs above the controls
         rather than under them. --}}
    <a href="{{ $links->index() }}" class="flex items-center gap-2 text-sm font-semibold tracking-tight text-slate-900 dark:text-white">
        @if (config('lusen.ui.logo'))
            {{-- Decorative, and empty alt on purpose: the name is right beside
                 it in text, so alt text would say the same thing twice - out
                 loud to a screen reader, and visibly to everybody the moment
                 the image failed to load. --}}
            <img src="{{ config('lusen.ui.logo') }}" alt="" class="h-6 w-auto shrink-0">
        @endif
        <span class="min-w-0 truncate">{{ $spec->title }}</span>
    </a>
    <p class="mt-1 mb-4 font-mono text-xs text-slate-500">v{{ $spec->version }}</p>

    @include('lusen::partials.search')


    @if (count($spec->servers) > 1)
        {{-- An API with a sandbox is two base URLs, and a reader who copies an
             example against the wrong one gets a confusing 401 rather than an
             obvious mistake. Switching rewrites the host in every example on
             the page, so what is copied is what was chosen - and it is what
             the playground sends to, so the call sent is the call copied.

             The configured servers and nothing else. `base_url` is the
             build's own origin, which on a laptop is localhost: the pages
             stopped printing it, and offering it here would put it back into
             every page and send the playground there the moment somebody
             picked it. The first one is what the pages print, so the script
             has something to rewrite from.

             Hidden until the script can actually rewrite anything; without it
             every example shows the first server, which is correct. --}}
        <label class="sr-only" for="lusen-server">{{ \Lusen\Support\Labels::get('base_url') }}</label>
        <select id="lusen-server" data-lusen-server hidden
                class="mb-4 w-full rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-600 hover:border-indigo-500 focus:border-indigo-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
            @foreach ($spec->servers as $serverLabel => $serverUrl)
                <option value="{{ rtrim($serverUrl, '/') }}">{{ $serverLabel }}</option>
            @endforeach
        </select>
    @endif

    <ul class="mt-8 space-y-6">
        @foreach ($spec->sections as $section)
            <li>
                <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ $section->name }}</span>
                <ul class="mt-2 space-y-1 border-l border-slate-200 dark:border-slate-800">
                    @foreach ($section->pages as $sectionPage)
                        <li>
                            <a href="{{ $links->page($sectionPage) }}"
                               @if (($current ?? null) === 'page:'.$sectionPage->id) aria-current="page" @endif
                               class="-ml-px block border-l py-1 pl-3 text-sm hover:border-indigo-500 hover:text-slate-900 dark:hover:text-white {{ ($current ?? null) === 'page:'.$sectionPage->id ? 'border-indigo-500 font-medium text-slate-900 dark:text-white' : 'border-transparent text-slate-600 dark:text-slate-400' }}">
                                {{ $sectionPage->title }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </li>
        @endforeach

        {{-- Which version of the API the sidebar is showing.

             Two versions in one sidebar is the whole API in one document,
             which is what a crawler and a reader without JavaScript should
             get - and twice the list for somebody integrating against one of
             them. This scopes it to the version they are reading, and because
             scoping alone would leave the sidebar saying `v2` over a `v1`
             page, choosing also goes to that version of what is open:
             VersionSwitch pairs the two editions of an operation the same way
             supersession does.

             Hidden until the script can do any of that. Without it the
             headings below still say which half is which. --}}
        @php($versionSwitch = \Lusen\Support\VersionSwitch::for($spec, $links, $current ?? null))

        @if ($versionSwitch->options !== [])
            <li class="border-t border-slate-200 pt-4 dark:border-slate-800"
                data-lusen-version-switch="{{ $versionSwitch->bound ? 'page' : 'free' }}" hidden>
                <label class="sr-only" for="lusen-version">{{ \Lusen\Support\Labels::get('api_version') }}</label>
                <select id="lusen-version" data-lusen-version
                        class="w-full rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-600 hover:border-indigo-500 focus:border-indigo-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
                    @foreach ($versionSwitch->options as $versionOption)
                        <option value="{{ $versionOption['name'] }}" data-href="{{ $versionOption['href'] }}" @selected($versionOption['selected'])>{{ $versionOption['label'] }}</option>
                    @endforeach
                </select>
            </li>
        @endif

        {{-- A version heading rather than "(v2)" on twenty group labels: the
             sidebar is scanned vertically, and one heading over eight groups
             reads faster than eight suffixes. Groups arrive newest version
             first, so this only has to notice the changes. --}}
        @php($sidebarVersion = false)

        @foreach ($spec->groups as $group)
            @if ($spec->isVersioned() && $sidebarVersion !== $group->version)
                @php($sidebarVersion = $group->version)
                <li class="border-t border-slate-200 pt-4 dark:border-slate-800" data-lusen-version-heading>
                    <span class="font-mono text-xs font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">
                        {{ $group->version === null ? 'Any version' : ($spec->apiVersion($group->version)?->label() ?? $group->version) }}
                    </span>
                </li>
            @endif

            <li data-lusen-group data-version="{{ $group->version }}">
                <a href="{{ $links->group($group) }}"
                   @if (($current ?? null) === 'group:'.$group->slug()) aria-current="page" @endif
                   class="text-xs font-semibold uppercase tracking-wider hover:text-slate-900 dark:hover:text-white {{ ($current ?? null) === 'group:'.$group->slug() ? 'text-slate-900 dark:text-white' : 'text-slate-500' }}">
                    {{ $group->name }}
                </a>
                <ul class="mt-2 space-y-1 border-l border-slate-200 dark:border-slate-800">
                    @foreach ($group->endpoints as $endpoint)
                        <li>
                            <a href="{{ $links->endpoint($endpoint) }}"
                               @if (($current ?? null) === 'endpoint:'.$endpoint->id) aria-current="page" @endif
                               class="-ml-px flex items-center gap-2 border-l py-1 pl-3 text-sm hover:border-indigo-500 hover:text-slate-900 dark:hover:text-white {{ ($current ?? null) === 'endpoint:'.$endpoint->id ? 'border-indigo-500 font-medium text-slate-900 dark:text-white' : 'border-transparent text-slate-600 dark:text-slate-400' }}">
                                @include('lusen::partials.method-badge', ['method' => $endpoint->method, 'compact' => true])
                                <span class="truncate">{{ $endpoint->summary ?? $endpoint->path() }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </li>
        @endforeach
    </ul>
</nav>
