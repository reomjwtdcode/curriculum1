<div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="text-lg font-semibold text-slate-900">Stack check</h2>
    <p class="mt-2 text-sm text-slate-600">Tailwind styles this card. Livewire updates the count, and Alpine controls the note.</p>

    <div class="mt-6 flex flex-wrap items-center gap-3">
        <button type="button" wire:click="increment" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">
            Livewire count: {{ $count }}
        </button>

        <div x-data="{ open: false }">
            <button type="button" x-on:click="open = ! open" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Toggle Alpine note
            </button>
            <span x-show="open" x-cloak class="ml-2 text-sm text-emerald-700">Alpine is working.</span>
        </div>
    </div>
</div>
