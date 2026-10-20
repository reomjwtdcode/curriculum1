@php($approvalStatus = $record['approval_status'] ?? 'draft')
<section class="mb-5 text-sm">
    @can('curricula.approve')
        <a href="{{ route('curricula.approvals') }}" class="mb-4 inline-block text-cobra-green underline">Back to curriculum approvals</a>
    @endcan
    @if ($record['approval_remarks'] ?? null)
        <p class="panel mb-4 p-4"><strong>OLOI remarks:</strong> {{ $record['approval_remarks'] }}</p>
    @endif
    @if (in_array($approvalStatus, ['draft', 'returned'], true))
        @can('curricula.submit')
            <form method="POST" action="{{ route('curricula.approval', $record['id']) }}">
                @csrf
                <input type="hidden" name="action" value="submit">
                <button class="button-primary" type="submit">Submit to OLOI for approval</button>
            </form>
        @endcan
    @elseif ($approvalStatus === 'submitted')
        @can('curricula.approve')
            <div class="panel space-y-4 p-5">
                <form method="POST" action="{{ route('curricula.approval', $record['id']) }}">
                    @csrf
                    <input type="hidden" name="action" value="approve">
                    <button class="button-primary" type="submit">Approve curriculum</button>
                </form>
                <form method="POST" action="{{ route('curricula.approval', $record['id']) }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="action" value="return">
                    <label for="approval-remarks" class="field-label">Remarks for corrections</label>
                    <textarea id="approval-remarks" name="remarks" maxlength="2000" required class="control" rows="3"></textarea>
                    <button class="button-secondary" type="submit">Return for corrections</button>
                </form>
            </div>
        @endcan
    @endif
</section>
