<div class="overflow-x-auto">
    <table class="catalog-table">
        <thead>
            <tr>
                <th>Catalog code</th>
                <th>Descriptive title</th>
                <th>Lecture units</th>
                <th>Laboratory units</th>
                <th>Total units</th>
                <th>Prerequisites</th>
                @if (($selectedCurriculum['testing'] ?? false) || ($selectedCurriculum['imported'] ?? false))
                    <th>Source</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $item)
                <tr
                    id="course-{{ hash('sha256', (string) $item['id']) }}"
                    tabindex="-1"
                >
                    <td
                        class="text-cobra-green font-semibold whitespace-nowrap"
                    >
                        {{ $item['code'] ?: 'No code' }}
                    </td>
                    <td class="min-w-[220px]">
                        <span
                            class="whitespace-pre-wrap"
                            >{{ $item['title'] ?: 'No title' }}</span
                        >
                        @if (($item['entry_type'] ?? '') === 'Elective slot')
                            <span class="mt-1 block text-xs text-slate-500"
                                >Elective slot</span
                            >
                        @endif
                    </td>
                    @foreach (['lecture_units', 'laboratory_units', 'units'] as $unitField)
                        <td>{{ $item['display_fields'][$unitField] }}</td>
                    @endforeach
                    <td class="min-w-[160px]">
                        <span
                            class="whitespace-pre-wrap"
                            >{{ $item['prerequisites'] ?? '—' }}</span
                        >
                    </td>
                    @if (($selectedCurriculum['testing'] ?? false) || ($selectedCurriculum['imported'] ?? false))
                        <td class="text-xs text-slate-500">
                            {{ ($selectedCurriculum['fictional'] ?? false) ? 'Fictional test data' : (($selectedCurriculum['source_kind'] ?? '') === 'manual' ? 'Manual entry' : ($item['source_page'] ? 'PDF p. '.$item['source_page'] : 'Added in revision')) }}
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
