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
    <header class="my-8 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">{{ $tracking ? 'Department Chair' : 'OLOI review' }}</p>
            <h1 class="text-cobra-green mt-2 text-3xl font-semibold">
                {{ $tracking ? 'Approval status' : 'Curriculum approvals' }}
            </h1>
            <p class="mt-3 text-sm text-slate-500">{{ $tracking ? 'Track drafts, approval requests, decisions, and remarks within your assigned college.' : 'Find curricula by status. Review submissions, then approve or request revisions with remarks.' }}</p>
        </div>
        <span class="badge"
            >{{ $publications->total() }} {{ $status === 'submitted' ? 'awaiting review' : 'records' }}</span
        >
    </header>
    <form
        data-approval-filters
        method="GET"
        action="{{ url()->current() }}"
        class="panel mb-6 grid items-end gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3"
    >
        <div>
            <label for="approval-status-filter" class="field-label"
                >Status</label
            >
            <select id="approval-status-filter" name="status" class="control">
                <option value="">All permitted statuses</option>
                @foreach (\App\Services\Curriculum\Catalog\CurriculumListService::STATUSES as $value => $label)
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
            <select id="approval-sort" name="sort" class="control">
                @foreach (\App\Services\Curriculum\Catalog\CurriculumListService::SORTS as $value => $label)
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
            <article
                class="panel flex flex-wrap items-center justify-between gap-5 p-6"
            >
                <div class="min-w-0 flex-1 basis-80">
                    <p class="eyebrow">{{ $college['name'] ?? 'College not mapped' }}</p>
                    <h2 class="mt-2 font-semibold text-slate-800">
                        {{ $program['name'] ?? 'Program not mapped' }}
                    </h2>
                    <p class="text-cobra-green mt-2 text-sm">{{ $record['label'] ?? 'Curriculum' }} &middot; {{ ($record['is_proposal'] ?? false) ? 'Proposal — version assigned on approval' : 'Version '.($record['version'] ?? 1) }}</p>
                    <div class="mt-3">
                        <x-curriculum-status
                            :status="$record['approval_status'] ?? 'draft'"
                        />
                    </div>
                    @if (($record['approval_status'] ?? '') === 'submitted')
                        <p class="mt-2 text-xs text-slate-500">Awaiting OLOI approval</p>
                    @endif
                    <x-curriculum-remarks
                        :remarks="$publication->review_remarks ?? []"
                    />
                    <details class="mt-3 text-sm text-slate-500">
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
                <a
                    class="button-primary"
                    href="{{ route('curricula.index', ['curriculum' => $publication->record_id, 'scope' => 'all']) }}"
                    >{{ $tracking ? 'View curriculum' : 'Review curriculum' }} &rarr;</a
                >
            </article>
        @empty
            <div class="panel p-10 text-center">
                <h2 class="text-cobra-green font-semibold">
                    {{ $status === 'submitted' ? 'No curricula awaiting approval' : 'No curricula match these filters' }}
                </h2>
                <p class="mt-3 text-sm text-slate-500">Try another status or reset the filters. Only curricula you have permission to view appear here.</p>
            </div>
        @endforelse
    </section>
    <div class="mt-6">{{ $publications->links() }}</div>
</main>
