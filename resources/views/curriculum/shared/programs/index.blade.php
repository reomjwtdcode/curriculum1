<main>
    <x-ui.layout.page-header
        title="Program requests"
        description="Propose a new program and track OLOI's review. Approved programs become available for curriculum entry."
        :count="$programRequests->total()"
        :count-label="$programRequests->total() === 1 ? 'request' : 'requests'"
    >
        @can ('curricula.create')
            <x-slot:actions>
                <a href="{{ route('curricula.programs.create') }}" class="button-primary">+ New program</a>
            </x-slot:actions>
        @endcan
    </x-ui.layout.page-header>
    <div class="space-y-4">
        @forelse ($programRequests as $programRequest)
            <article
                class="panel request-record"
            >
                <div class="request-record-content">
                    <p class="context-label">{{ $colleges->get($programRequest->college_key)['name'] ?? '' }}</p>
                    <h2 class="mt-3 text-lg font-semibold">
                        {{ $programRequest->name }}
                    </h2>
                    <p class="mt-1 text-sm text-muted">{{ $programRequest->majors->isNotEmpty() ? 'Majors / Tracks: '.$programRequest->majors->pluck('name')->implode(', ') : 'No majors specified' }}</p>
                    <dl class="program-request-metadata">
                        <div>
                            <dt>Requested by</dt>
                            <dd>{{ $programRequest->author->name }}</dd>
                        </div>
                        <div>
                            <dt>Updated</dt>
                            <dd><time datetime="{{ $programRequest->updated_at->toIso8601String() }}">{{ $programRequest->updated_at->format('M j, Y') }}</time></dd>
                        </div>
                    </dl>
                </div>
                <div class="request-record-action">
                    <x-curriculum-status :status="$programRequest->status" />
                    <a
                        href="{{ route('curricula.programs.show', $programRequest->id) }}"
                        class="button-primary"
                        >Open request &rarr;</a
                    >
                </div>
            </article>
        @empty
            <section class="panel p-10 text-center">
                <h2 class="text-cobra-green text-lg font-semibold">
                    No program requests yet
                </h2>
                <p class="mt-3 text-sm text-muted">Existing programs are already available in curriculum entry. New requests within your scope will appear here.</p>
            </section>
        @endforelse
    </div>
    <div class="mt-6">{{ $programRequests->links() }}</div>
</main>
