@use('App\Services\Curriculum\Approval\ApprovalStatus')
@props(['status' => ApprovalStatus::DRAFT])
@php
    // Labels come from ApprovalStatus::LABELS. An unexpected value is shown as-is instead of pretending to be Draft.
    // Class names are written out in full so Tailwind keeps them in the built CSS.
    $classes = [
        ApprovalStatus::DRAFT => 'status-badge-draft',
        ApprovalStatus::SUBMITTED => 'status-badge-submitted',
        ApprovalStatus::AWAITING_CHED => 'status-badge-awaiting-ched',
        ApprovalStatus::APPROVED => 'status-badge-approved',
        ApprovalStatus::RETURNED => 'status-badge-returned',
    ];
    $label = ApprovalStatus::LABELS[$status] ?? (string) $status;
@endphp
<span class="status-badge {{ $classes[$status] ?? 'status-badge-draft' }}">
    <span class="h-2 w-2 shrink-0 rounded-full bg-current" aria-hidden="true"></span>
    {{ $label }}
</span>
