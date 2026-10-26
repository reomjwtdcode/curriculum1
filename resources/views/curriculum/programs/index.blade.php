<main class="mx-auto max-w-6xl px-5 py-8 sm:px-9">
    <a href="{{ route('curricula.index') }}" class="text-cobra-green text-sm"
        >&larr; Back to curricula</a
    >
    <header class="my-8 flex flex-wrap items-end justify-between gap-5">
        <div>
            <p class="eyebrow">Academic programs</p>
            <h1 class="text-cobra-green mt-2 text-3xl font-semibold">
                Program requests
            </h1>
            <p class="mt-3 max-w-2xl text-sm leading-relaxed text-slate-500">Propose a new program and track OLOI's review. Approved programs become available for curriculum entry.</p>
        </div>
        @can ('curricula.create')
            <a
                href="{{ route('curricula.programs.create') }}"
                class="button-primary"
                >+ New program</a
            >
        @endcan
    </header>
    <div class="space-y-4">
        @forelse ($programRequests as $programRequest)
            <article
                class="panel flex flex-wrap items-center justify-between gap-5 p-6"
            >
                <div class="min-w-0 flex-1">
                    <p class="eyebrow">{{ $colleges->get($programRequest->college_key)['name'] ?? '' }}</p>
                    <h2 class="mt-3 text-lg font-semibold">
                        {{ $programRequest->name }}
                    </h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $programRequest->majors->isNotEmpty() ? 'Majors / Tracks: '.$programRequest->majors->pluck('name')->implode(', ') : 'No majors specified' }}</p>
                    <p class="mt-3 text-xs text-slate-500">Requested by {{ $programRequest->author->name }} &middot; Updated {{ $programRequest->updated_at->format('M j, Y') }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <x-curriculum-status :status="$programRequest->status" />
                    <a
                        href="{{ route('curricula.programs.show', $programRequest->id) }}"
                        class="button-secondary"
                        >Open request &rarr;</a
                    >
                </div>
            </article>
        @empty
            <section class="panel p-10 text-center">
                <h2 class="text-cobra-green text-lg font-semibold">
                    No program requests yet
                </h2>
                <p class="mt-3 text-sm text-slate-500">Existing programs are already available in curriculum entry. New requests within your scope will appear here.</p>
            </section>
        @endforelse
    </div>
    <div class="mt-6">{{ $programRequests->links() }}</div>
</main>
