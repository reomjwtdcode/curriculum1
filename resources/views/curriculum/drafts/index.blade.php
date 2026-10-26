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
                class="hover:text-cobra-green text-slate-500"
                >Approval status &rarr;</a
            >
        @endcan
    </nav>
    <header class="my-8 flex flex-wrap items-end justify-between gap-5">
        <div>
            <p class="eyebrow">Your workspace</p>
            <h1
                class="text-cobra-green mt-2 text-3xl font-semibold tracking-tight"
            >
                {{ auth()->user()->can('curricula.revise-approved') ? 'Revision drafts' : 'Drafts' }}
            </h1>
            <p class="mt-3 max-w-xl text-sm leading-relaxed text-slate-500">{{ auth()->user()->can('curricula.revise-approved') ? 'Continue your proposed changes to approved curricula. Revisions receive an official version only after OLOI approval.' : 'Continue your saved work. Draft proposals receive an official version only after OLOI approval.' }}</p>
        </div>
        @if ($drafts->isNotEmpty() && auth()->user()->can('curricula.create'))
            <a class="button-primary" href="{{ route('curricula.create') }}"
                >+ Start a curriculum</a
            >
        @endif
    </header>
    @if ($proposals->isNotEmpty())
        <section
            class="mb-6 grid gap-4 md:grid-cols-2"
            aria-label="Saved curriculum proposals"
        >
            @foreach ($proposals as $proposal)
                <article class="panel p-5">
                    <x-curriculum-status
                        :status="$proposal->source_record['approval_status']"
                    />
                    <h2 class="mt-4 text-lg font-semibold text-slate-800">
                        {{ $proposal->source_record['label'] ?: 'Untitled proposal' }}
                    </h2>
                    <p class="mt-2 text-sm text-slate-500">{{ $programs->get($proposal->source_record['program_id'])['name'] ?? 'Program not mapped' }}</p>
                    <p class="mt-2 text-xs text-slate-500">Draft proposal · Saved {{ $proposal->updated_at->diffForHumans() }}</p>
                    <div class="mt-5 flex flex-wrap gap-3">
                        <a
                            class="button-secondary"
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
                    class="font-semibold text-slate-800"
                >
                    Saved progress
                    <span class="badge ml-2">{{ $drafts->count() }}</span>
                </h2>
                <span class="text-xs text-slate-500">Not yet submitted</span>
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
                    <h3 class="mt-6 text-xl font-semibold text-slate-800">
                        A place for your work in progress
                    </h3>
                    <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-slate-500">No unfinished drafts yet. Start entering a curriculum and choose <strong>Save unfinished draft</strong> whenever you need to pause.</p>
                    <a
                        href="{{ route('curricula.create') }}"
                        class="button-primary mt-6"
                        >+ Start a curriculum</a
                    >
                    <p class="mt-4 text-xs text-slate-500">You can save progress even when subject details are incomplete.</p>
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
                                    class="text-xs text-slate-500"
                                    datetime="{{ $draft->updated_at->toIso8601String() }}"
                                    title="{{ $draft->updated_at->format('M j, Y g:i A T') }}"
                                    >Saved {{ $draft->updated_at->diffForHumans() }}</time
                                >
                            </div>
                            <h3
                                class="mt-4 text-lg font-semibold break-words text-slate-800"
                            >
                                {{ ($draft->payload['title'] ?? '') ?: 'Untitled curriculum' }}
                            </h3>
                            <p class="mt-2 text-sm leading-relaxed text-slate-500">{{ $programs->get($draft->program_key)['name'] ?? 'Program not mapped' }}</p>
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
        <p class="mt-5 text-sm leading-relaxed text-slate-500">Already submitted a curriculum? Visit <a class="text-cobra-green underline" href="{{ route('curricula.approval-status') }}">Approval status</a> to see OLOI decisions and remarks.</p>
    @endcan
</main>
