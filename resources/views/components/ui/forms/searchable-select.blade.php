<div data-searchable-select class="relative min-w-0">
    <label
        id="{{ $id }}-label"
        for="{{ $id }}"
        class="field-label"
        >{{ $label }}</label
    >
    <button
        type="button"
        data-select-trigger
        class="control disabled:text-muted flex items-center justify-between gap-3 text-left disabled:cursor-not-allowed disabled:bg-stone-100"
        aria-haspopup="listbox"
        aria-expanded="false"
        aria-controls="{{ $id }}"
        aria-labelledby="{{ $id }}-label {{ $id }}-value"
    >
        <span
            id="{{ $id }}-value"
            data-select-label
            class="truncate"
            >{{ $placeholder }}</span
        >
        <svg class="h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m5 7.5 5 5 5-5" /></svg>
    </button>
    <div
        id="{{ $id }}-choices"
        data-select-panel
        class="absolute right-0 left-0 z-30 mt-2 rounded-lg border border-stone-200 bg-white p-2 shadow-lg"
        hidden
    >
        <label for="{{ $id }}-search" class="sr-only"
            >Search {{ $label }}</label
        >
        <input
            id="{{ $id }}-search"
            type="search"
            data-select-search
            class="control mb-2"
            placeholder="Search options…"
            autocomplete="off"
        />
        <select
            id="{{ $id }}"
            name="{{ $model }}"
            data-filter
            class="control overflow-x-hidden overflow-y-auto overscroll-contain whitespace-normal"
            size="6"
            aria-labelledby="{{ $id }}-label"
            aria-describedby="{{ $model }}-error"
        >
            @foreach ($choices as $choice)
                <option value="{{ $choice['id'] }}">
                    {{ $choice['name'] }}
                </option>
            @endforeach
        </select>
        <p data-select-empty class="text-muted p-2 text-sm" hidden>No matching options.</p>
    </div>
    <x-ui.forms.field-error :field="$model" />
</div>
