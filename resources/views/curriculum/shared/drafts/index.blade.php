<main class="mx-auto max-w-6xl px-5 py-8 sm:px-9 sm:py-10">
    <nav
        aria-label="Draft navigation"
        class="flex flex-wrap items-center justify-between gap-4 text-sm"
    >
        <a
            href="{{ route('curricula.index') }}"
            class="text-cobra-green hover:underline"
            >&larr; Back to curricula</a
        >
        @can ('curricula.view-assigned')
            <a
                href="{{ route('curricula.approval-status') }}"
                class="hover:text-cobra-green text-muted"
                >Approval status &rarr;</a
            >
        @endcan
    </nav>
    <header class="request-list-heading my-8 flex flex-wrap items-center justify-between gap-6">
        <div>
            <h1
                class="text-cobra-green mt-2 text-3xl font-semibold tracking-tight"
            >
                {{ auth()->user()->can('curricula.revise-approved') ? 'Revision drafts' : 'Drafts' }}
            </h1>
            <p class="mt-3 max-w-xl text-sm leading-relaxed text-muted">{{ auth()->user()->can('curricula.revise-approved') ? 'Continue your proposed changes to approved curricula. Revisions receive an official version only after OLOI approval.' : 'Continue your saved work. Draft proposals receive an official version only after OLOI approval.' }}</p>
        </div>
        <p class="request-list-count"><strong>{{ $proposals->count() }}</strong><span>{{ $proposals->count() === 1 ? 'saved proposal' : 'saved proposals' }}</span></p>
        @if ($drafts->isNotEmpty() && auth()->user()->can('curricula.create'))
            <a class="button-primary" href="{{ route('curricula.create') }}"
                >+ Start a curriculum</a
            >
        @endif
    </header>
    @if ($proposals->isNotEmpty())
        <section
            class="mb-6 space-y-4"
            aria-label="Saved curriculum proposals"
        >
            @foreach ($proposals as $proposal)
                <article class="panel request-record">
                    <div class="request-record-content">
                    <h2 class="text-lg font-semibold text-ink">
                        {{ $proposal->source_record['label'] ?: 'Untitled proposal' }}
                    </h2>
                    <p class="mt-2 text-sm text-muted">{{ $programs->get($proposal->source_record['program_id'])['name'] ?? 'Program not mapped' }}</p>
                    <p class="mt-2 text-xs text-muted">Draft proposal · Saved {{ $proposal->updated_at->diffForHumans() }}</p>
                    </div>
                    <div class="request-record-action">
                        <x-curriculum-status :status="$proposal->source_record['approval_status']" />
                        <a
                            class="button-primary"
                            href="{{ route('curricula.edit', $proposal->record_id) }}"
                            >Continue editing</a
                        >
                        <a
                            class="button-secondary"
                            href="{{ route('curricula.index', ['curriculum' => $proposal->record_id, 'scope' => 'all']) }}"
                            >Review and submit</a
                        >
                    </div>
                </article>
            @endforeach
        </section>
    @endif
    @if ($proposals->isEmpty() && auth()->user()->can('curricula.revise-approved'))
        <section class="panel revision-empty" aria-labelledby="revision-empty-title">
            <div class="revision-empty-content">
                <span class="revision-empty-icon" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6Zm0 0v6h6M8 13h8M8 17h5" /></svg>
                </span>
                <h2 id="revision-empty-title" class="mt-5 text-xl font-semibold text-ink">No revision drafts yet</h2>
                <p class="mt-3 max-w-xl text-sm leading-relaxed text-muted">Open an approved curriculum to begin a revision. Your saved proposal will appear here so you can continue editing or review it before submission.</p>
                <a href="{{ route('curricula.index', ['status' => 'approved']) }}" class="button-primary mt-5">Browse approved curricula</a>
            </div>
            <div class="revision-empty-note">
                <h3 class="font-semibold text-cobra-green">Approved versions stay available</h3>
                <p class="mt-2 text-sm leading-relaxed text-muted">Changes are prepared as a separate proposal. An official version is assigned only after OLOI approval.</p>
            </div>
        </section>
    @endif
    @can ('curricula.create')
        <section
            class="panel overflow-hidden"
            aria-labelledby="saved-drafts-heading"
        >
            <div
                class="flex items-center justify-between gap-3 border-b border-stone-100 px-6 py-4"
            >
                <h2
                    id="saved-drafts-heading"
                    class="font-semibold text-ink"
                >
                    Saved progress
                    <span class="badge ml-2">{{ $drafts->count() }}</span>
                </h2>
                <span class="text-xs text-muted">Not yet submitted</span>
            </div>
            @if ($drafts->isEmpty())
                <div class="px-6 py-16 text-center">
                    <div
                        class="bg-cobra-green/5 text-cobra-green mx-auto flex h-16 w-16 items-center justify-center rounded-2xl"
                        aria-hidden="true"
                    >
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6Z" />
                            <path d="M14 3v6h6M8 13h8M8 17h5" />
                        </svg>
                    </div>
                    <h3 class="mt-6 text-xl font-semibold text-ink">
                        A place for your work in progress
                    </h3>
                    <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-muted">No unfinished drafts yet. Start entering a curriculum and choose <strong>Save unfinished draft</strong> whenever you need to pause.</p>
                    <a
                        href="{{ route('curricula.create') }}"
                        class="button-primary mt-6"
                        >+ Start a curriculum</a
                    >
                    <p class="mt-4 text-xs text-muted">You can save progress even when subject details are incomplete.</p>
                </div>
            @else
                <div class="grid gap-4 p-5 md:grid-cols-2">
                    @foreach ($drafts as $draft)
                        <article
                            class="flex flex-col rounded-xl border border-stone-200 bg-white p-5"
                        >
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <span
                                    class="badge bg-clsu-yellow/20 text-brand-brown"
                                    >In progress</span
                                >
                                <time
                                    class="text-xs text-muted"
                                    datetime="{{ $draft->updated_at->toIso8601String() }}"
                                    title="{{ $draft->updated_at->format('M j, Y g:i A T') }}"
                                    >Saved {{ $draft->updated_at->diffForHumans() }}</time
                                >
                            </div>
                            <h3
                                class="mt-4 text-lg font-semibold break-words text-ink"
                            >
                                {{ ($draft->payload['title'] ?? '') ?: 'Untitled curriculum' }}
                            </h3>
                            <p class="mt-2 text-sm leading-relaxed text-muted">{{ $programs->get($draft->program_key)['name'] ?? 'Program not mapped' }}</p>
                            <div class="mt-auto pt-5">
                                <a
                                    class="button-secondary w-full justify-center"
                                    href="{{ route('curricula.drafts.edit', $draft->id) }}"
                                    >Continue editing &rarr;<span
                                        class="sr-only"
                                        >{{ ($draft->payload['title'] ?? '') ?: 'Untitled curriculum' }}</span
                                    ></a
                                >
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
        <p class="mt-5 text-sm leading-relaxed text-muted">Already submitted a curriculum? Visit <a class="text-cobra-green underline" href="{{ route('curricula.approval-status') }}">Approval status</a> to see OLOI decisions and remarks.</p>
    @endcan
</main>
