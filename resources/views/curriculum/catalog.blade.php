<div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h2 class="text-lg font-semibold text-slate-800">Subject catalog <span class="ml-2 text-sm font-normal text-slate-400">{{ $subjects->total() }} occurrences</span></h2><p class="text-xs text-slate-500">Grouped by department · Each row is a curriculum occurrence</p></div>
@forelse (collect($subjects->items())->groupBy('department_name') as $name => $items)
    <section class="panel mb-5" wire:key="catalog-department-{{ $name }}">
        <div class="flex items-center justify-between gap-3 border-b border-stone-100 px-5 py-4"><h3 class="font-semibold text-cobra-green">{{ $name }}</h3><span class="text-xs text-slate-400">{{ $items->count() }} on this page</span></div>
        <div class="overflow-x-auto"><table class="catalog-table"><thead><tr><th>Subject</th><th>Program</th><th>Effective year / Version</th><th>Units</th><th><span class="sr-only">Subject history</span></th></tr></thead><tbody>
            @foreach ($items as $subject)
                <tr wire:key="subject-{{ $subject['id'] }}">
                    <td class="min-w-[240px]"><button type="button" wire:click="showHistory(@js(\App\Services\Curriculum\CatalogComparison::identity($subject)))" class="text-left font-semibold text-cobra-green hover:underline">{{ $subject['code'] ?: 'No code' }}</button><p class="mt-1 whitespace-pre-wrap text-slate-700">{{ $subject['title'] ?: 'No title' }}</p>@if ($subject['similar_match'])<span class="mt-2 inline-block text-xs text-brand-brown">Close spelling match</span>@endif</td>
                    <td class="min-w-[190px] max-w-[250px] text-xs leading-relaxed text-slate-500">{{ $subject['program_name'] }}@if (isset($subject['provenance']))<p class="mt-2 font-semibold text-brand-brown">{{ $subject['provenance'] }} - {{ $subject['entry_type'] }}</p>@if ($subject['elective_group'])<p class="mt-1">{{ $subject['elective_group'] }}</p>@endif @endif</td>
                    <td class="whitespace-nowrap"><p class="font-medium">{{ $subject['effective_year'] ?? 'Not mapped' }}</p><p class="mt-1 text-xs text-slate-500">{{ $subject['version'] === null ? 'Unversioned' : 'Version '.$subject['version'] }} @if ($subject['is_latest'])<span class="ml-1 text-cobra-green">· Latest</span>@endif</p></td>
                    <td>{{ $subject['units'] ?? '—' }}</td>
                    <td><button type="button" wire:click="showHistory(@js(\App\Services\Curriculum\CatalogComparison::identity($subject)))" class="whitespace-nowrap text-xs font-semibold text-cobra-green hover:underline">View history →</button></td>
                </tr>
            @endforeach
        </tbody></table></div>
    </section>
@empty
    <div class="panel px-6 py-14 text-center"><h3 class="text-lg font-semibold text-cobra-green">No matching subjects</h3><p class="mt-3 text-sm text-slate-500">Try a shorter code or title, include close spellings, or clear the filters.</p><button type="button" wire:click="resetFilters" class="button-secondary mt-5">Clear filters</button></div>
@endforelse
@if ($subjects->hasPages())<div class="mt-6">{{ $subjects->links() }}</div>@endif
