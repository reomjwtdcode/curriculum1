@php($oad = $record['oad_details'] ?? ['bor_resolution' => null, 'form_code' => null, 'complete' => false])
@if ($oad['complete'])
    <p class="text-cobra-green text-sm font-semibold" role="status">OAD details complete</p>
@else
    <div class="text-brand-brown text-sm" role="status">
        <p class="font-semibold">OAD details pending</p>
        <p class="mt-1 text-xs">
            @if ($oad['bor_resolution'] === null)
                <span class="block">Missing: BOR Resolution No.</span>
            @endif
            @if ($oad['form_code'] === null)
                <span class="block">Missing: form code</span>
            @endif
            <span class="block text-muted">The OAD Checklist prints blanks until OAD adds them.</span>
        </p>
    </div>
@endif
