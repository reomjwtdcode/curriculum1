@php($oad = $record['oad_details'] ?? ['bor_resolution' => null, 'form_code' => null, 'complete' => false])
<details class="border-t border-stone-100 px-5 py-4 sm:px-7" @if ($errors->has('bor_resolution') || $errors->has('form_code')) open @endif>
    <summary class="cursor-pointer text-sm font-semibold text-cobra-green focus-visible:outline-cobra-green">OAD details for the OAD Checklist</summary>
    <p id="oad-details-help" class="mt-3 text-sm text-muted">The BOR Resolution No. prints in the checklist header; the form code prints in its footer. They apply to this version only. Leave a field empty if it is not known yet.</p>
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
        <button type="submit" class="button-secondary">Save OAD details</button>
    </form>
    <x-ui.forms.field-error field="bor_resolution" />
    <x-ui.forms.field-error field="form_code" />
</details>
