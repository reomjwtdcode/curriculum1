@php($approvalStatus = $record['approval_status'] ?? 'draft')
<section class="mb-5 text-sm">
    @can('curricula.approve')
        <a href="{{ route('curricula.approvals') }}" class="mb-4 inline-block text-cobra-green underline">Back to curriculum approvals</a>
    @endcan
    <x-curriculum-remarks :remarks="$record['approval_feedback'] ?? []" :show-empty="true" />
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
                <form method="POST" action="{{ route('curricula.approval', $record['id']) }}" class="space-y-3">
                    @csrf
                    <label for="approval-remarks" class="text-base font-semibold text-brand-brown">OLOI review remarks</label>
                    <textarea id="approval-remarks" name="remarks" maxlength="2000" class="control mt-2 text-base leading-relaxed" rows="5">{{ old('remarks') }}</textarea>
                    <p class="text-sm text-slate-500">Required when requesting corrections. Optional when approving. Saved remarks are visible to the Department Chair.</p>
                    <div class="flex flex-wrap gap-3">
                        <button class="button-primary" type="submit" name="action" value="approve">Approve curriculum</button>
                        <button class="button-secondary" type="submit" name="action" value="return">Return for corrections</button>
                    </div>
                </form>
            </div>
        @endcan
    @endif
</section>
