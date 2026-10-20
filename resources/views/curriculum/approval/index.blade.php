@php
    $tracking = $tracking ?? false;
@endphp
<main class="mx-auto max-w-6xl px-5 py-8 sm:px-9">
    <a href="{{ route('curricula.index') }}" class="text-sm text-cobra-green">&larr; Back to curricula</a>
    <header class="my-8 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">{{ $tracking ? 'Department Chair' : 'OLOI review' }}</p>
            <h1 class="mt-2 text-3xl font-semibold text-cobra-green">{{ $tracking ? 'Approval status' : 'Curriculum approvals' }}</h1>
            <p class="mt-3 text-sm text-slate-500">{{ $tracking ? 'Track submitted, approved, and returned versions within your assigned college, including OLOI remarks.' : 'Review submitted checklists, then approve or return them with remarks for corrections.' }}</p>
        </div>
        <span class="badge">{{ $publications->total() }} {{ $tracking ? 'requests' : 'awaiting review' }}</span>
    </header>
    <section class="space-y-4" aria-label="Submitted curricula">
        @forelse ($publications as $publication)
            @php
                $record = $publication->source_record;
                $program = $programs->get($record['program_id'] ?? '');
                $college = $colleges->get($program['college_id'] ?? '');
            @endphp
            <article class="panel flex flex-wrap items-center justify-between gap-5 p-6">
                <div>
                    <p class="eyebrow">{{ $college['name'] ?? 'College not mapped' }}</p>
                    <h2 class="mt-2 font-semibold text-slate-800">{{ $program['name'] ?? 'Program not mapped' }}</h2>
                    <p class="mt-2 text-sm text-cobra-green">{{ $record['label'] ?? 'Curriculum' }} &middot; Version {{ $record['version'] ?? 1 }}</p>
                    <p class="mt-2 font-semibold text-cobra-green">{{ ['submitted' => 'Awaiting OLOI approval', 'approved' => 'Approved', 'returned' => 'Returned for corrections'][$record['approval_status']] }}</p>
                    @if ($tracking)
                        @if (!empty($record['approval_remarks']))
                            <p class="mt-3 whitespace-pre-wrap text-sm text-brand-brown"><strong>OLOI remarks:</strong> {{ $record['approval_remarks'] }}</p>
                        @endif
                        <details class="mt-3 text-sm text-slate-500">
                            <summary class="cursor-pointer text-cobra-green">Approval history and remarks</summary>
                            <ol class="mt-3 space-y-3">
                                @forelse (array_reverse($record['approval_history'] ?? []) as $event)
                                    <li>
                                        <strong>{{ ucfirst($event['to']) }}</strong>
                                        <span> &middot; {{ \Illuminate\Support\Carbon::parse($event['at'])->timezone(config('app.timezone'))->format('M j, Y g:i A T') }}</span>
                                        @if (!empty($event['remarks']))
                                            <p class="mt-1 whitespace-pre-wrap">{{ $event['remarks'] }}</p>
                                        @endif
                                    </li>
                                @empty
                                    <li>No approval history recorded.</li>
                                @endforelse
                            </ol>
                        </details>
                    @endif
                </div>
                <a class="button-primary" href="{{ route('curricula.index', ['curriculum' => $publication->record_id, 'scope' => 'all']) }}">{{ $tracking ? 'View curriculum' : 'Review curriculum' }} &rarr;</a>
            </article>
        @empty
            <div class="panel p-10 text-center">
                <h2 class="font-semibold text-cobra-green">{{ $tracking ? 'No approval requests yet' : 'No curricula awaiting approval' }}</h2>
                <p class="mt-3 text-sm text-slate-500">Curricula appear here once submitted for approval. Unsubmitted drafts remain in the curriculum explorer.</p>
            </div>
        @endforelse
    </section>
    <div class="mt-6">{{ $publications->links() }}</div>
</main>
