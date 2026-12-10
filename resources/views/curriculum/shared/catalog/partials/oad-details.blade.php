@use('App\Services\Curriculum\Approval\ApprovalStatus')
@php
    $oad = $record['oad_details'] ?? ['bor_resolution' => null, 'form_code' => null, 'ched_noted_on' => null, 'complete' => false];
    // OLOI enters the CHED date when recording CHED's approval; Admin can correct it on the approved version.
    $showChedDate = ApprovalStatus::of($record) === ApprovalStatus::APPROVED;
@endphp
<details class="border-t border-stone-100 px-5 py-4 sm:px-7" @if ($errors->hasAny(['bor_resolution', 'form_code', 'ched_noted_on'])) open @endif>
    <summary class="cursor-pointer text-sm font-semibold text-cobra-green focus-visible:outline-cobra-green">Details for the Program of Study and OAD Checklist</summary>
    <p id="oad-details-help" class="mt-3 text-sm text-muted">The BOR Resolution No. prints on both versions of the Program of Study and on the OAD Checklist. The form code prints in the OAD Checklist footer.@if ($showChedDate) The date CHED noted the contents prints on the Final Version of the Program of Study.@endif They apply to this version only. Leave a field empty if it is not known yet.</p>
    <form method="POST" action="{{ route('curricula.oad-details.update', $record['id']) }}" class="mt-4 flex flex-wrap items-end gap-3">
        @csrf
        @method('PUT')
        <div>
            <label for="oad-bor-resolution" class="field-label">BOR Resolution No.</label>
            <input id="oad-bor-resolution" type="text" name="bor_resolution" maxlength="100" pattern="\d+(-\d{4})?" title="Use numbers only, like 43 or 43-2024." class="control" aria-describedby="oad-details-help" placeholder="e.g. 43-2024" value="{{ old('bor_resolution', $oad['bor_resolution']) }}" />
        </div>
        <div class="min-w-0 flex-1 basis-72">
            <label for="oad-form-code" class="field-label">Form code</label>
            <input id="oad-form-code" type="text" name="form_code" maxlength="191" class="control w-full" aria-describedby="oad-details-help" placeholder="e.g. ACA.OAD.YYY.F.183 (Revision No. 0; August 12, 2024)" value="{{ old('form_code', $oad['form_code']) }}" />
        </div>
        @if ($showChedDate)
            <div>
                <label for="oad-ched-noted-on" class="field-label">Date CHED noted the contents</label>
                <input id="oad-ched-noted-on" type="date" name="ched_noted_on" max="{{ now(config('curriculum.timezone'))->toDateString() }}" class="control" aria-describedby="oad-details-help" value="{{ old('ched_noted_on', $oad['ched_noted_on'] ?? null) }}" />
            </div>
        @endif
        <button type="submit" class="button-secondary">Save details</button>
    </form>
    <x-ui.forms.field-error field="bor_resolution" />
    <x-ui.forms.field-error field="form_code" />
    <x-ui.forms.field-error field="ched_noted_on" />
</details>
