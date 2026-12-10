{{-- The change log of one curriculum series (ChangeLogController::index). Newest first. --}}
<main>
    <x-ui.layout.page-header
        title="Change log"
        :description="$program.' · '.$label.'. Every change to this curriculum, across all its versions: who made it and when.'"
        :count="$entries->count()"
        :count-label="$entries->count() === 1 ? 'entry' : 'entries'"
        :back="route('curricula.index', ['curriculum' => $id, 'scope' => 'all'])"
        back-label="Back to the curriculum"
    >
        @if ($canDownload)
            <x-slot:actions>
                <a class="button-secondary" href="{{ route('curricula.change-log.download', $id) }}" download>Download change log (PDF)</a>
            </x-slot:actions>
        @endif
    </x-ui.layout.page-header>
    @if ($entries->isEmpty())
        <section class="panel p-5 sm:p-6">
            <h2 class="text-lg font-semibold text-cobra-green">No changes recorded yet</h2>
            <p class="mt-2 text-muted">Changes appear here as soon as someone saves, submits, reviews or updates this curriculum.</p>
        </section>
    @else
        {{-- A table on wide screens; each row becomes a compact card below 64rem (see .records-table). --}}
        <div class="records-table-wrap">
            <table class="records-table change-log-table" aria-label="Change log">
                <thead>
                    <tr>
                        <th scope="col">Date and time</th>
                        <th scope="col">Changed by</th>
                        <th scope="col">Version</th>
                        <th scope="col">Change</th>
                        <th scope="col">Details</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        <tr>
                            <td data-label="Date and time">
                                <time datetime="{{ $entry['at']->toIso8601String() }}">{{ $entry['at']->timezone(config('curriculum.timezone'))->format('M j, Y g:i A') }}</time>
                            </td>
                            <td data-label="Changed by">
                                {{ $entry['who'] }}
                                @if ($entry['role'])
                                    <span class="block text-xs text-muted">{{ $entry['role'] }}</span>
                                @endif
                            </td>
                            <td data-label="Version">{{ $entry['version'] }}</td>
                            <td data-label="Change" class="font-semibold text-ink">{{ $entry['change'] }}</td>
                            <td data-label="Details" class="change-log-details">
                                @foreach ($entry['details'] as $line)
                                    <p class="break-words">{{ $line }}</p>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</main>
