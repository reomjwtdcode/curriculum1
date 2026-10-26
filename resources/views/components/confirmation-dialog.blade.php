<dialog
    id="curriculum-confirmation"
    class="confirmation-dialog"
    aria-labelledby="confirmation-title"
    aria-describedby="confirmation-message"
>
    <div class="confirmation-accent" aria-hidden="true"></div>
    <div class="relative p-6 sm:p-8">
        <button
            type="button"
            data-confirm-cancel
            class="confirmation-close"
            aria-label="Cancel confirmation"
        >
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" /></svg>
        </button>
        <div class="confirmation-icon" aria-hidden="true">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                <path d="M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6l-8-3Z" />
                <path d="m8.5 12 2.5 2.5 4.5-5" />
            </svg>
        </div>
        <p class="eyebrow mt-5">Confirm your action</p>
        <h2
            id="confirmation-title"
            class="mt-2 text-2xl font-semibold tracking-tight text-slate-900"
        ></h2>
        <p id="confirmation-message" class="mt-3 text-sm leading-relaxed text-slate-600"></p>
        <div class="mt-5 rounded-xl border border-stone-200 bg-stone-50 p-4">
            <p class="text-xs font-medium text-slate-500">Curriculum</p>
            <p data-confirm-curriculum class="text-cobra-green mt-1 text-sm font-semibold break-words"></p>
        </div>
    </div>
    <div
        class="flex flex-wrap justify-end gap-3 border-t border-stone-100 bg-stone-50 px-6 py-5 sm:px-8"
    >
        <button
            type="button"
            data-confirm-cancel
            data-confirm-initial
            class="button-secondary"
            autofocus
        >
            Cancel
        </button>
        <button
            type="button"
            data-confirm-accept
            class="button-primary"
        ></button>
    </div>
</dialog>
