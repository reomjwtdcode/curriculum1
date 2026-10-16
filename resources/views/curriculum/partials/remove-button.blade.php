@can ('import-curricula')
    @if (config('curriculum.temporary_removal_enabled') && ($record['imported'] ?? false))
        <details class="mt-4 text-sm" data-removal-confirmation>
            <summary
                class="text-brand-brown cursor-pointer font-semibold underline"
            >
                Remove curriculum
            </summary>
            <div
                class="mt-3 rounded-lg border border-stone-200 bg-stone-50 p-4"
            >
                <p class="font-semibold">Remove {{ $record['label'] }}?</p>
                <p class="mt-2">This hides the curriculum and its subjects from the catalog. The private record and source PDF are retained. There is no restore button yet. Close this section to cancel.</p>
                <form
                    method="POST"
                    action="{{ route('curricula.destroy', ['curriculum' => $record['id']], false) }}"
                    class="mt-4"
                >
                    @csrf
                    @method ('DELETE')
                    <button type="submit" class="button-primary">
                        Confirm removal
                    </button>
                </form>
            </div>
        </details>
    @endif
@endcan
