@php
    // $preview: the entry page's live preview (EntryPreview). No outer panel, "preview-" IDs, and hints instead of
    // "not recorded" texts. Without it, the curriculum page renders as before.
    $isPreview = $preview ?? false;
    $p = $isPreview ? 'preview-' : '';
@endphp
@unless ($isPreview)
<section class="panel mb-5 p-5 sm:p-7" aria-labelledby="curriculum-outcomes-heading">
    <h3 id="curriculum-outcomes-heading" class="text-cobra-green text-lg font-semibold">Program components</h3>
@endunless
    <section @class(['mt-5' => ! $isPreview]) aria-labelledby="{{ $p }}saved-peo-heading">
        <h4 id="{{ $p }}saved-peo-heading" class="break-words font-semibold text-ink">{{ $programObjectives['heading'] }}</h4>
        @if ($programObjectives['introduction'] !== '')
            <p class="mt-3 text-sm"><span class="whitespace-pre-wrap">{{ $programObjectives['introduction'] }}</span></p>
        @endif
        <dl class="mt-3 space-y-3 text-sm">
            @forelse ($programObjectives['items'] as $objective)
                <div class="grid grid-cols-[4rem_minmax(0,1fr)] gap-3">
                    <dt class="font-semibold">{{ $objective['label'] }}</dt>
                    @if ($objective['description'] !== '')
                        <dd class="min-w-0 break-words"><span class="whitespace-pre-wrap">{{ $objective['description'] }}</span></dd>
                    @else
                        <dd @class(['min-w-0 break-words', 'text-muted' => $isPreview])><span class="whitespace-pre-wrap">{{ $isPreview ? "Type this PEO's description in the form." : '(blank)' }}</span></dd>
                    @endif
                </div>
            @empty
                <div><dt class="sr-only">PEOs</dt><dd class="text-muted">{{ $isPreview ? 'Your PEOs appear here as you type them.' : 'No PEOs recorded in this version.' }}</dd></div>
            @endforelse
        </dl>
    </section>
    <section class="mt-6 border-t border-workspace-line pt-5" aria-labelledby="{{ $p }}saved-statements-heading">
        <h4 id="{{ $p }}saved-statements-heading" class="font-semibold text-ink">{{ $programObjectives['outcome_heading'] }}</h4>
        @if ($programObjectives['outcome_introduction'] !== '')
            <p class="mt-3 text-sm"><span class="whitespace-pre-wrap">{{ $programObjectives['outcome_introduction'] }}</span></p>
        @endif
        @forelse ($outcomeGroups as $group)
            <h5 class="mt-5 break-words font-semibold text-ink">{{ $group['label'] }}</h5>
            <dl class="mt-3 space-y-3 text-sm">
                @forelse ($group['rows'] as $outcome)
                    <div class="grid grid-cols-[3rem_minmax(0,1fr)] gap-3">
                        <dt class="break-words font-semibold">{{ $outcome['code'] !== '' ? $outcome['code'] : '(blank)' }}</dt>
                        @if ($outcome['statement'] !== '')
                            <dd class="min-w-0 break-words"><span class="whitespace-pre-wrap">{{ $outcome['statement'] }}</span></dd>
                        @else
                            <dd @class(['min-w-0 break-words', 'text-muted' => $isPreview])><span class="whitespace-pre-wrap">{{ $isPreview ? "Type this outcome's statement in the form." : 'Statement not recorded in this version.' }}</span></dd>
                        @endif
                    </div>
                @empty
                    <div><dt class="sr-only">Outcomes</dt><dd class="text-muted">{{ $isPreview ? 'Outcomes you add to this section appear here.' : 'No outcomes recorded for this group in this version.' }}</dd></div>
                @endforelse
            </dl>
        @empty
            <p class="mt-3 text-sm text-muted">{{ $isPreview ? 'Your outcome sections appear here.' : 'No outcome sections recorded in this version.' }}</p>
        @endforelse
    </section>
    <section class="mt-6 border-t border-workspace-line pt-5" aria-labelledby="{{ $p }}saved-relationships-heading">
        <h4 id="{{ $p }}saved-relationships-heading" class="font-semibold text-ink">Program outcomes and their relationship with the PEOs</h4>
        @forelse ($outcomeGroups as $group)
            <h5 id="{{ $p }}saved-matrix-{{ $group['key'] }}" class="mt-5 break-words font-semibold text-ink">{{ $group['label'] }}</h5>
            @if ($group['rows'])
                <div class="mt-3 overflow-x-auto" role="region" aria-labelledby="{{ $p }}saved-matrix-{{ $group['key'] }}" tabindex="0">
                    <table class="catalog-table">
                        <thead>
                            <tr>
                                <th scope="col">Code</th>
                                <th scope="col" class="min-w-80">Outcome statement</th>
                                @foreach ($programObjectives['items'] as $objective)
                                    <th scope="col" class="min-w-16 whitespace-nowrap">{{ $objective['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($group['rows'] as $outcome)
                                <tr>
                                    <th scope="row">{{ $outcome['code'] !== '' ? $outcome['code'] : '(blank)' }}</th>
                                    <td><span class="whitespace-pre-wrap">{{ $outcome['description'] !== '' ? $outcome['description'] : '(blank)' }}</span></td>
                                    @foreach ($programObjectives['items'] as $objective)
                                        <td class="text-center">
                                            @if (in_array($objective['id'], $outcome['peo_ids'], true))
                                                <span aria-label="Linked to {{ $objective['label'] }}">&#10003;</span>
                                            @else
                                                <span class="sr-only">Not linked to {{ $objective['label'] }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="mt-3 text-sm text-muted">{{ $isPreview ? 'Outcomes you add to this section appear here.' : 'No relationships recorded for this group.' }}</p>
            @endif
        @empty
            <p class="mt-3 text-sm text-muted">{{ $isPreview ? 'Relationship tables appear once you add outcome sections.' : 'No outcome relationship tables recorded in this version.' }}</p>
        @endforelse
    </section>
@unless ($isPreview)
</section>
@endunless
