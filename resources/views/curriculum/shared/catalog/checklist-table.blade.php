<div class="overflow-x-auto">
    <table class="catalog-table checklist-table">
        <colgroup>
            <col class="checklist-code-column" />
            <col />
            <col class="checklist-unit-column" />
            <col class="checklist-unit-column" />
            <col class="checklist-unit-column" />
            <col class="checklist-prerequisite-column" />
        </colgroup>
        <thead>
            <tr>
                <th scope="col">Catalog code</th>
                <th scope="col">Descriptive title</th>
                <th scope="col" class="checklist-units">Lecture units</th>
                <th scope="col" class="checklist-units">Laboratory units</th>
                <th scope="col" class="checklist-units">Total units</th>
                <th scope="col">Prerequisites</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $item)
                <tr
                    id="course-{{ hash('sha256', (string) $item['id']) }}"
                    tabindex="-1"
                >
                    <td class="text-cobra-green font-semibold">
                        {{ $item['code'] ?: 'No code' }}
                    </td>
                    <td>
                        <span
                            class="whitespace-pre-wrap"
                            >{{ $item['title'] ?: 'No title' }}</span
                        >
                        @if (($item['entry_type'] ?? '') === 'Elective slot')
                            <span class="text-muted mt-1 block text-xs"
                                >Elective slot</span
                            >
                        @endif
                    </td>
                    @foreach (['lecture_units', 'laboratory_units', 'units'] as $unitField)
                        <td class="checklist-units">
                            {{ $item['display_fields'][$unitField] }}
                        </td>
                    @endforeach
                    <td>
                        <span
                            class="whitespace-pre-wrap"
                            >{{ $item['prerequisites'] ?? '—' }}</span
                        >
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
