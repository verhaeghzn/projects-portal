@extends('layouts.app')

@section('title', 'Projects API')

@push('head')
<style>
    .api-docs-code {
        background-color: var(--color-gray-900);
        color: var(--color-gray-100);
    }

    .api-docs-code-copyable {
        padding-right: 5.5rem;
    }

    .api-docs-copy {
        position: absolute;
        top: 0.75rem;
        right: 0.75rem;
        background-color: rgb(255 255 255 / 0.1);
        color: #fff;
    }

    .api-docs-copy:hover {
        background-color: rgb(255 255 255 / 0.2);
    }
</style>
@endpush

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12">
    <div class="max-w-3xl mb-8 sm:mb-10">
        <div class="w-12 h-1 bg-primary mb-4" aria-hidden="true"></div>
        <h1 class="text-3xl sm:text-4xl font-heading text-tue-black mb-3">Projects API</h1>
        <p class="text-base sm:text-lg text-gray-700">
            A read-only list of open Mechanical Engineering thesis projects for a machine-to-machine client.
            The token belongs on that client's backend. Do not ship it inside a mobile or browser app.
        </p>
    </div>

    <div class="lg:grid lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-10">
        <nav class="mb-8 lg:mb-0" aria-label="On this page">
            <div class="lg:sticky lg:top-6 rounded-lg border border-gray-200 bg-gray-50 p-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-3">On this page</p>
                <ul class="space-y-2 text-sm">
                    <li><a href="#authentication" class="link-primary">Authentication</a></li>
                    <li><a href="#list-projects" class="link-primary">List projects</a></li>
                    <li><a href="#example" class="link-primary">Example</a></li>
                    <li><a href="#fields" class="link-primary">Fields</a></li>
                    <li><a href="#errors" class="link-primary">Errors</a></li>
                </ul>
            </div>
        </nav>

        <div class="space-y-10 min-w-0">
            <section id="authentication" class="scroll-mt-6">
                <h2 class="text-2xl font-heading text-tue-black mb-3">Authentication</h2>
                <p class="text-gray-700 mb-4">
                    Each token identifies one machine user. Send it as a bearer token. Administrators create, rotate, and revoke tokens in the admin panel.
                </p>
                <pre class="api-docs-code overflow-x-auto rounded-lg text-sm p-4"><code>Authorization: Bearer YOUR_TOKEN</code></pre>
            </section>

            <section id="list-projects" class="scroll-mt-6">
                <h2 class="text-2xl font-heading text-tue-black mb-3">List projects</h2>
                <p class="text-gray-700 mb-4">
                    Returns every published project that is not yet assigned to a student, ordered by title.
                    A project offered as both a bachelor and a master thesis appears twice, once for each <code class="text-sm bg-gray-100 px-1 rounded">type</code>, with the same slug.
                    Responses are cached for up to 10 minutes, and the cache is cleared when a project is saved.
                    Each token can make 60 requests per minute.
                </p>
                <p class="mb-4">
                    <span class="inline-flex items-center rounded-md bg-primary px-2 py-1 text-xs font-semibold text-white">GET</span>
                    <code class="ml-2 text-sm break-all">{{ $endpoint }}</code>
                </p>
                <div class="relative">
                    <pre id="curl-example" class="api-docs-code api-docs-code-copyable overflow-x-auto rounded-lg text-sm p-4"><code>{!! e($curl) !!}</code></pre>
                    <button type="button" class="api-docs-copy absolute top-3 right-3 rounded-md px-2 py-1 text-xs" data-copy-target="curl-example">Copy</button>
                </div>
            </section>

            <section id="example" class="scroll-mt-6">
                <h2 class="text-2xl font-heading text-tue-black mb-3">Example</h2>
                <p class="text-gray-700 mb-4">A successful response is <code class="text-sm bg-gray-100 px-1 rounded">200</code> with this shape. The project below is illustrative.</p>
                <pre class="api-docs-code overflow-x-auto rounded-lg text-sm p-4"><code>{!! e($exampleJson) !!}</code></pre>
            </section>

            <section id="fields" class="scroll-mt-6">
                <h2 class="text-2xl font-heading text-tue-black mb-3">Fields</h2>
                <div class="overflow-x-auto rounded-lg border border-gray-200">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-left text-gray-600">
                            <tr>
                                <th class="px-4 py-3 font-semibold">Field</th>
                                <th class="px-4 py-3 font-semibold">Type</th>
                                <th class="px-4 py-3 font-semibold">Meaning</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 text-gray-800">
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">slug</td>
                                <td class="px-4 py-3">string</td>
                                <td class="px-4 py-3">Project slug. Together with <span class="font-mono text-xs">type</span>, this identifies a row.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">url</td>
                                <td class="px-4 py-3">string</td>
                                <td class="px-4 py-3">Project page on this portal. Unless the project is published publicly, the page asks visitors to sign in with their TU/e account first.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">title</td>
                                <td class="px-4 py-3">string</td>
                                <td class="px-4 py-3">Project title.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">summary</td>
                                <td class="px-4 py-3">string</td>
                                <td class="px-4 py-3">Short description used on the project list.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">description</td>
                                <td class="px-4 py-3">string or null</td>
                                <td class="px-4 py-3">Full project text, as plain text. Null when the project has no full text; use <span class="font-mono text-xs">summary</span> in that case.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">type</td>
                                <td class="px-4 py-3">string</td>
                                <td class="px-4 py-3"><span class="font-mono text-xs">bachelor_thesis</span> or <span class="font-mono text-xs">master_thesis</span>.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">project_number</td>
                                <td class="px-4 py-3">string or null</td>
                                <td class="px-4 py-3">Portal project number, for example <span class="font-mono text-xs">25MOMREMM01</span>.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">organization</td>
                                <td class="px-4 py-3">string</td>
                                <td class="px-4 py-3">Organization name. University projects use <span class="font-mono text-xs">TU/e</span>.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">image_url</td>
                                <td class="px-4 py-3">string or null</td>
                                <td class="px-4 py-3">Absolute URL of the featured image, or null.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">methods</td>
                                <td class="px-4 py-3">array of strings</td>
                                <td class="px-4 py-3">Nature tags, such as Numerical or Experimental.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">tags</td>
                                <td class="px-4 py-3">array of strings</td>
                                <td class="px-4 py-3">Focus tags, such as Metals or 3D printing.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">section</td>
                                <td class="px-4 py-3">object or null</td>
                                <td class="px-4 py-3"><span class="font-mono text-xs">slug</span> and <span class="font-mono text-xs">name</span> of the first supervisor's section.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">group</td>
                                <td class="px-4 py-3">object or null</td>
                                <td class="px-4 py-3"><span class="font-mono text-xs">name</span> and <span class="font-mono text-xs">url</span> of the first supervisor's group. <span class="font-mono text-xs">url</span> may be null.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">supervisors</td>
                                <td class="px-4 py-3">array of objects</td>
                                <td class="px-4 py-3"><span class="font-mono text-xs">name</span>, <span class="font-mono text-xs">email</span>, and <span class="font-mono text-xs">avatar_url</span>, in portal order. <span class="font-mono text-xs">avatar_url</span> is an absolute profile picture URL, or null when the supervisor has no photo. An external supervisor has <span class="font-mono text-xs">email</span> and <span class="font-mono text-xs">avatar_url</span> null.</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">updated_at</td>
                                <td class="px-4 py-3">string</td>
                                <td class="px-4 py-3">ISO-8601 timestamp.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section id="errors" class="scroll-mt-6">
                <h2 class="text-2xl font-heading text-tue-black mb-3">Errors</h2>
                <div class="overflow-x-auto rounded-lg border border-gray-200">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-left text-gray-600">
                            <tr>
                                <th class="px-4 py-3 font-semibold">Status</th>
                                <th class="px-4 py-3 font-semibold">When</th>
                                <th class="px-4 py-3 font-semibold">Body</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 text-gray-800">
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">401</td>
                                <td class="px-4 py-3">Missing, unknown, or revoked token.</td>
                                <td class="px-4 py-3 font-mono text-xs">{"message": "Unauthorized"}</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">429</td>
                                <td class="px-4 py-3">More than 60 requests in a minute for that token.</td>
                                <td class="px-4 py-3">Too Many Attempts.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('[data-copy-target]').forEach(function (button) {
        button.addEventListener('click', function () {
            var source = document.getElementById(button.getAttribute('data-copy-target'));
            if (!source || !navigator.clipboard) {
                return;
            }

            navigator.clipboard.writeText(source.innerText).then(function () {
                var original = button.textContent;
                button.textContent = 'Copied';
                setTimeout(function () {
                    button.textContent = original;
                }, 1500);
            });
        });
    });
</script>
@endpush
