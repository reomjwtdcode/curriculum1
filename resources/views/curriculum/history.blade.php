@if ($historyData['records'] !== [])
    <section id="subject-history" tabindex="-1" class="panel mb-7 scroll-mt-5 border-clsu-gold/50 outline-none" aria-labelledby="history-title">
        <div class="flex items-start justify-between gap-4 border-b border-stone-100 px-5 py-4">
            <div><p class="eyebrow">Across the catalog</p><h2 id="history-title" class="mt-1 text-xl font-semibold text-cobra-green">{{ $historyData['records'][0]['code'] ?: 'Uncoded subject' }} · Subject history</h2><p class="mt-2 text-xs leading-relaxed text-slate-500">{{ count($historyData['records']) }} occurrences across all programs, effective years, and versions. Highlighted fields have different recorded values.</p></div>
            <button type="button" wire:click="$set('history', '')" class="button-secondary px-3" aria-label="Close subject history">✕</button>
        </div>
        <div class="border-b border-stone-100 px-5 py-3 text-xs text-slate-600">@if ($historyData['differences'])<span class="font-semibold text-brand-brown">Differences: </span>{{ implode(', ', $historyData['differences']) }}. Changes may be intentional and need review.@else All compared fields have matching recorded values.@endif</div>
        <div class="overflow-x-auto"><table class="catalog-table"><thead><tr><th>Program / Curriculum</th>@foreach ($fields as $field => $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>
            @foreach ($historyData['records'] as $subject)
                <tr wire:key="history-{{ $subject['id'] }}"><td class="min-w-[230px]"><p class="text-xs font-medium">{{ $subject['program_name'] }}</p>@if (isset($subject['provenance']))<p class="mt-1 text-xs font-semibold text-brand-brown">{{ $subject['provenance'] }}</p>@endif<p class="mt-1 text-xs text-slate-500">{{ $subject['effective_year'] ?? 'Year not mapped' }} · {{ $subject['version'] === null ? 'Unversioned' : 'Version '.$subject['version'] }}</p><button type="button" wire:click="openCurriculum(@js($subject['curriculum_id']))" class="mt-2 text-xs font-semibold text-cobra-green hover:underline">Open curriculum →</button></td>@foreach ($fields as $field => $label)<td class="min-w-[90px] align-top"><span @class(['whitespace-pre-wrap', 'diff-value' => isset($historyData['differences'][$field])])>{{ ($subject[$field] ?? null) === '' ? '(blank)' : ($subject[$field] ?? '—') }}</span></td>@endforeach</tr>
            @endforeach
        </tbody></table></div>
    </section>
@endif
