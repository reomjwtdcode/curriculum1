@can ('curricula.remove')
    @if (config('curriculum.temporary_removal_enabled') && ($record['imported'] ?? false))
        <details
            @class (['text-sm', 'mt-4' => !($compact ?? false)])
            data-removal-confirmation
        >
            <summary
                class="hover:text-brand-brown focus-visible:outline-brand-brown cursor-pointer text-xs font-medium text-muted transition focus-visible:outline-2"
            >
                Delete curriculum
            </summary>
            <div
                class="mt-3 rounded-lg border border-stone-200 bg-stone-50 p-4"
            >
                <p class="font-semibold">Delete {{ $record['label'] }}?</p>
                <p class="mt-2">Choose specific versions below, or delete every version of this curriculum. Archived records and source PDFs are retained. Close this section to cancel.</p>
                <form
                    method="POST"
                    action="{{ route('curricula.destroy', ['curriculum' => $record['id']], false) }}"
                    class="mt-4"
                >
                    @csrf
                    @method ('DELETE')
                    @include ('curriculum.shared.catalog.partials.removal-filters')
                    <input type="hidden" name="scope" value="selected" />
                    <fieldset class="mb-4 space-y-2">
                        <legend class="mb-2 font-semibold">
                            Versions to delete
                        </legend>
                        @foreach (collect($data['curricula'] ?? [$record])->filter(fn ($version) => ($version['series_id'] ?? $version['id']) === ($record['series_id'] ?? $record['id']))->sortBy('version') as $version)
                            <label class="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    name="versions[]"
                                    value="{{ $version['id'] }}"
                                    @checked ($version['id'] === $record['id'])
                                />
                                <span
                                    >{{ ($version['is_proposal'] ?? false) ? 'Proposal' : 'Version '.$version['version'] }} — {{ $version['label'] }}</span
                                >
                            </label>
                        @endforeach
                    </fieldset>
                    <button
                        type="submit"
                        class="button-secondary text-brand-brown"
                    >
                        Delete selected versions
                    </button>
                </form>
                <form
                    method="POST"
                    action="{{ route('curricula.destroy', ['curriculum' => $record['id']], false) }}"
                    class="mt-4"
                >
                    @csrf
                    @method ('DELETE')
                    @include ('curriculum.shared.catalog.partials.removal-filters')
                    <input type="hidden" name="scope" value="all" />
                    <p class="mb-2">Delete all versions, including those not selected above.</p>
                    <button
                        type="submit"
                        class="button-secondary text-brand-brown"
                    >
                        Delete all versions
                    </button>
                </form>
            </div>
        </details>
    @endif
@endcan
