<div class="overflow-x-auto">
    <table class="catalog-table checklist-table">
        <colgroup>
            <col class="checklist-code-column" />
            <col />
            <col class="checklist-unit-column" />
            <col class="checklist-unit-column" />
            <col class="checklist-unit-column" />
            <col class="checklist-prerequisite-column" />
            @if (($selectedCurriculum['testing'] ?? false) || ($selectedCurriculum['imported'] ?? false))
                <col class="checklist-source-column" />
            @endif
        </colgroup>
        <thead>
            <tr>
                <th scope="col">Catalog code</th>
                <th scope="col">Descriptive title</th>
                <th scope="col" class="checklist-units">Lecture units</th>
                <th scope="col" class="checklist-units">Laboratory units</th>
                <th scope="col" class="checklist-units">Total units</th>
                <th scope="col">Prerequisites</th>
                @if (($selectedCurriculum['testing'] ?? false) || ($selectedCurriculum['imported'] ?? false))
                    <th scope="col">Source</th>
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
                        class="text-cobra-green font-semibold"
                    >
                        {{ $item['code'] ?: 'No code' }}
                    </td>
                    <td>
                        <span
                            class="whitespace-pre-wrap"
                            >{{ $item['title'] ?: 'No title' }}</span
                        >
                        @if (($item['entry_type'] ?? '') === 'Elective slot')
                            <span class="mt-1 block text-xs text-muted"
                                >Elective slot</span
                            >
                        @endif
                    </td>
                    @foreach (['lecture_units', 'laboratory_units', 'units'] as $unitField)
                        <td class="checklist-units">{{ $item['display_fields'][$unitField] }}</td>
                    @endforeach
                    <td>
                        <span
                            class="whitespace-pre-wrap"
                            >{{ $item['prerequisites'] ?? '—' }}</span
                        >
                    </td>
                    @if (($selectedCurriculum['testing'] ?? false) || ($selectedCurriculum['imported'] ?? false))
                        <td class="text-muted">
                            {{ ($selectedCurriculum['fictional'] ?? false) ? 'Fictional test data' : (($selectedCurriculum['source_kind'] ?? '') === 'manual' ? 'Manual entry' : ($item['source_page'] ? 'PDF p. '.$item['source_page'] : 'Added in revision')) }}
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
