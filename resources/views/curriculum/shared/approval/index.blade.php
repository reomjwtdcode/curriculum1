@php
    $tracking = $tracking ?? false;
@endphp
<main class="mx-auto max-w-6xl px-5 py-8 sm:px-9">
    <a href="{{ route('curricula.index') }}" class="text-cobra-green text-sm"
        >&larr; Back to curricula</a
    >
    <a
        href="{{ route('curricula.programs') }}"
        class="text-cobra-green ml-5 text-sm underline"
        >Program requests</a
    >
    <header
        class="request-list-heading my-8 flex flex-wrap items-center justify-between gap-6"
    >
        <div>
            <h1 class="text-cobra-green mt-2 text-3xl font-semibold">
                {{ $tracking ? 'Approval status' : 'Curriculum approvals' }}
            </h1>
            <p class="text-muted mt-3 text-sm">{{ $tracking ? 'Track drafts, approval requests, decisions, and remarks within your assigned college.' : 'Find curricula by status. Review submissions, then approve or request revisions with remarks.' }}</p>
        </div>
        <p class="request-list-count"><strong>{{ $publications->total() }}</strong><span>{{ $status === 'submitted' ? 'awaiting review' : 'records' }}</span></p>
    </header>
    <form
        data-approval-filters
        method="GET"
        action="{{ url()->current() }}"
        class="panel approval-filters mb-6"
    >
        <div>
            <label for="approval-status-filter" class="field-label"
                >Status</label
            >
            <select
                id="approval-status-filter"
                name="status"
                class="control branded-select"
            >
                <option value="">All permitted statuses</option>
                @foreach (\App\Services\Curriculum\Catalog\ListService::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected ($status === $value)>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="approval-sort" class="field-label"
                >Sort curricula</label
            >
            <select
                id="approval-sort"
                name="sort"
                class="control branded-select"
            >
                @foreach (\App\Services\Curriculum\Catalog\ListService::SORTS as $value => $label)
                    <option value="{{ $value }}" @selected ($sort === $value)>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="flex items-center gap-3">
            <button type="submit" class="button-primary">Apply filters</button>
            <a
                href="{{ url()->current() }}"
                class="text-cobra-green text-sm underline"
                >Reset</a
            >
        </div>
    </form>
    <section class="space-y-4" aria-label="Curriculum results">
        @forelse ($publications as $publication)
            @php
                $record = $publication->source_record;
                $program = $programs->get($record['program_id'] ?? '');
                $college = $colleges->get($program['college_id'] ?? '');
            @endphp
            <article class="panel request-record">
                <div class="request-record-content">
                    <p class="context-label">{{ $college['name'] ?? 'College not mapped' }}</p>
                    <h2 class="text-ink mt-2 font-semibold">
                        {{ $program['name'] ?? 'Program not mapped' }}
                    </h2>
                    <p class="text-cobra-green mt-2 text-sm">{{ $record['label'] ?? 'Curriculum' }} &middot; {{ ($record['is_proposal'] ?? false) ? 'Proposal — version assigned on approval' : 'Version '.($record['version'] ?? 1) }}</p>
                    <x-curriculum-remarks
                        :remarks="$publication->review_remarks ?? []"
                    />
                    <details class="approval-history text-muted text-sm">
                        <summary class="text-cobra-green cursor-pointer">
                            Approval history and remarks
                        </summary>
                        <ol class="mt-3 space-y-3">
                            @forelse (array_reverse($record['approval_history'] ?? []) as $event)
                                <li>
                                    <strong>{{ ucfirst($event['to']) }}</strong>
                                    <span>
                                        &middot; {{ \Illuminate\Support\Carbon::parse($event['at'])->timezone(config('app.timezone'))->format('M j, Y g:i A T') }}</span
                                    >
                                    @if (!empty($event['remarks']))
                                        <p class="mt-1 whitespace-pre-wrap">{{ $event['remarks'] }}</p>
                                    @endif
                                </li>
                            @empty
                                <li>No approval history recorded.</li>
                            @endforelse
                        </ol>
                    </details>
                </div>
                <div class="request-record-action">
                    <x-curriculum-status
                        :status="$record['approval_status'] ?? 'draft'"
                    />
                    @if (($record['approval_status'] ?? '') === 'submitted')
                        <p class="text-muted text-sm">Awaiting OLOI approval</p>
                    @endif
                    <a
                        class="button-primary"
                        href="{{ route('curricula.index', ['curriculum' => $publication->record_id, 'scope' => 'all']) }}"
                        >{{ $tracking ? 'View curriculum' : 'Review curriculum' }} &rarr;</a
                    >
                </div>
            </article>
        @empty
            <div class="panel p-10 text-center">
                <h2 class="text-cobra-green font-semibold">
                    {{ $status === 'submitted' ? 'No curricula awaiting approval' : 'No curricula match these filters' }}
                </h2>
                <p class="text-muted mt-3 text-sm">Try another status or reset the filters. Only curricula you have permission to view appear here.</p>
            </div>
        @endforelse
    </section>
    <div class="mt-6">{{ $publications->links() }}</div>
</main>
