@props(['status' => 'draft'])
@php
    $label = match ($status) {
        'submitted' => 'For Approval',
        'approved' => 'Approved',
        'returned' => 'For Revision',
        default => 'Draft',
    };
@endphp
<span @class([
    'status-badge',
    'status-badge-draft' => ! in_array($status, ['submitted', 'approved', 'returned'], true),
    'status-badge-submitted' => $status === 'submitted',
    'status-badge-approved' => $status === 'approved',
    'status-badge-returned' => $status === 'returned',
])>
    <span class="h-2 w-2 shrink-0 rounded-full bg-current" aria-hidden="true"></span>
    {{ $label }}
</span>
