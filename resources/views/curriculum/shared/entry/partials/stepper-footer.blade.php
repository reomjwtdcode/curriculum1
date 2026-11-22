{{-- Shown under every entry step: save the work so far, or move between steps (public/js/entry/stepper.js). --}}
<div data-step-footer class="entry-step-footer">
    <button type="button" data-save-working-draft class="button-secondary">
        <span class="sm:hidden">Save draft</span><span class="hidden sm:inline">Save unfinished draft</span>
    </button>
    <div class="entry-step-moves">
        <button type="button" data-step-back class="button-secondary">
            &larr; Back
        </button>
        <button type="button" data-step-next class="button-primary">
            Next &rarr;
        </button>
    </div>
    <p data-step-lock-reason role="status" class="w-full text-right text-sm text-brand-brown" hidden></p>
</div>
{{-- Marks where the bar would sit if it were not pinned; stepper.js watches it to tell when the bar floats. --}}
<div data-step-footer-end aria-hidden="true"></div>
