<x-ui.forms.searchable-select
    :id="$selectorPrefix.'-program'"
    model="program"
    label="Program (required)"
    :options="$programOptions"
    placeholder="Choose a program"
/>
<div data-major-container>
    <x-ui.forms.searchable-select
        :id="$selectorPrefix.'-major'"
        model="major"
        label="Major / Track (optional)"
        :options="$majorOptions"
        placeholder="Choose a program first"
    />
    <p data-major-help class="mt-2 text-xs text-muted">After choosing a program, select its major / track or choose No major / track when none applies.</p>
</div>
