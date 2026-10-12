<x-searchable-select :id="$selectorPrefix.'-program'" model="program" label="Program (required)"
    :options="$programOptions" placeholder="Choose a program" />
<div>
    @if ($majorOptions)
        <x-searchable-select :id="$selectorPrefix.'-major'" model="major" label="Major / Track (required)"
            :options="$majorOptions" placeholder="Choose a major or track" />
        <p class="mt-2 text-xs text-slate-500">Choose the major or track covered by this checklist.</p>
    @else
        <label for="{{ $selectorPrefix }}-major" class="field-label">Major / Track</label>
        <input id="{{ $selectorPrefix }}-major" class="control bg-stone-50" readonly
            value="{{ $program === '' ? 'Choose a program first' : 'No majors or tracks listed' }}"
            aria-describedby="{{ $selectorPrefix }}-major-help major-error">
        <p id="{{ $selectorPrefix }}-major-help" class="mt-2 text-xs text-slate-500">Choices come from the supplied program inventory. Programs without a listed specialization can be saved without one.</p>
        <x-field-error field="major" />
    @endif
</div>
