<x-searchable-select
    :id="$selectorPrefix.'-program'"
    model="program"
    label="Program (required)"
    :options="$programOptions"
    placeholder="Choose a program"
/>
<div data-major-container>
    <x-searchable-select
        :id="$selectorPrefix.'-major'"
        model="major"
        label="Major / Track"
        :options="$majorOptions"
        placeholder="Choose a program first"
    />
    <p data-major-help class="mt-2 text-xs text-slate-500">Choices come from the supplied program inventory. Programs without a listed specialization can be saved without one.</p>
</div>
