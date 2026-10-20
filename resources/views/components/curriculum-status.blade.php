@props(['status' => 'draft'])
@php
    $label = match ($status) {
        'submitted' => 'For approval',
        'approved' => 'Approved',
        'returned' => 'Returned for corrections',
        default => 'Draft',
    };
@endphp
<span @class([
    'inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm font-semibold',
    'border-stone-200 bg-stone-100 text-slate-600' => $status === 'draft',
    'border-clsu-gold/40 bg-clsu-yellow/20 text-brand-brown' => $status === 'submitted',
    'border-clsu-green/30 bg-clsu-green/10 text-cobra-green' => $status === 'approved',
    'border-brand-orange/30 bg-brand-orange/10 text-brand-brown' => $status === 'returned',
])>
    <span class="h-2 w-2 shrink-0 rounded-full bg-current" aria-hidden="true"></span>
    {{ $label }}
</span>
