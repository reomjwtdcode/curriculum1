@use('App\Services\Curriculum\Approval\ApprovalStatus')
@php($approvalStatus = ApprovalStatus::of($record))
@php($returnReason = ApprovalStatus::returnReasonText($record['return_reason'] ?? null))
<section class="review-workspace panel mb-6 p-5 text-sm sm:p-6" aria-labelledby="review-workspace-heading">
    <header class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h3 id="review-workspace-heading" class="text-lg font-semibold text-cobra-green">Review and approval</h3>
        <x-curriculum.status :status="$approvalStatus" />
    </header>
    @can('curricula.approve')
        <a href="{{ route('curricula.approvals') }}" class="text-link mb-4 inline-block"><span aria-hidden="true">&larr;</span> Back to curriculum approvals</a>
    @endcan
    <div class="grid items-start gap-6 xl:grid-cols-2">
    <div>
        <x-curriculum.remarks :remarks="$record['approval_feedback'] ?? []" :show-empty="true" :manage-curriculum="$record['id']" :filter-state="$state ?? []" heading-tag="h4" />
        <x-ui.forms.field-error field="review_management" />
        <x-ui.forms.field-error field="confirmed" />
    </div>
    <div class="review-next-action">
    @if ($approvalStatus === ApprovalStatus::APPROVED)
        <h4 class="font-semibold text-cobra-green">Approved curriculum</h4>
        <p class="mt-2 text-muted">Approved by OLOI and CHED. This official version is preserved. Any permitted edits are saved as a separate proposal for review.</p>
    @elseif ($approvalStatus === ApprovalStatus::AWAITING_CHED)
        <p class="mb-4 text-muted">Approved by OLOI, waiting for CHED approval. Editing is locked until OLOI records CHED's decision.</p>
    @elseif ($approvalStatus === ApprovalStatus::SUBMITTED)
        <p class="mb-4 text-muted">Submitted to OLOI. Editing is locked while this curriculum awaits a review decision.</p>
    @elseif ($approvalStatus === ApprovalStatus::RETURNED)
        <p class="mb-4 font-semibold text-brand-brown">{{ $returnReason ?? 'Returned for corrections' }} by OLOI.</p>
    @elseif ($approvalStatus === ApprovalStatus::DRAFT)
        <p class="mb-4 text-muted">Prepare and review the checklist before submitting it to OLOI.</p>
    @endif
    @if (!empty($record['proposal_id']) && !($record['is_proposal'] ?? false))
        <div class="panel mb-4 space-y-3 p-5">
            <h4 class="font-semibold text-cobra-green">A proposal is in progress</h4>
            <p class="text-muted">Open the saved proposal to view its status and continue the review.</p>
            <a class="button-secondary" href="{{ route('curricula.index', ['curriculum' => $record['proposal_id'], 'scope' => 'all']) }}">Open proposal</a>
        </div>
    @endif
    @if ($record['newer_version_id'] ?? null)
        <div class="panel mb-4 space-y-3 border border-clsu-green/30 p-5 text-base">
            <h4 class="text-lg font-semibold text-cobra-green">Viewing an earlier version</h4>
            <p class="leading-relaxed text-muted">You are viewing Version {{ $record['version'] }}. Version {{ $record['newer_version_number'] }} is <strong>{{ ApprovalStatus::LABELS[$record['newer_version_status']] ?? 'Draft' }}</strong>.</p>
            @if ($record['newer_version_status'] === ApprovalStatus::SUBMITTED)
                <p class="leading-relaxed text-muted">Corrections have been saved and submitted to OLOI. Approval and return actions are available to OLOI on Version {{ $record['newer_version_number'] }}.</p>
            @elseif ($record['newer_version_status'] === ApprovalStatus::DRAFT)
                <p class="leading-relaxed text-muted">A newer draft has been saved. Open it to continue editing or submit it for approval.</p>
            @endif
            <a class="button-primary" href="{{ route('curricula.index', ['curriculum' => $record['newer_version_id'], 'scope' => 'all']) }}">{{ $record['newer_version_status'] === ApprovalStatus::DRAFT ? 'Open saved corrections' : (auth()->user()?->can('curricula.approve') && $record['newer_version_status'] === ApprovalStatus::SUBMITTED ? 'Review Version '.$record['newer_version_number'] : 'Open Version '.$record['newer_version_number']) }}</a>
        </div>
    @endif
    @if ($approvalStatus === ApprovalStatus::RETURNED && empty($record['newer_version_id']))
        <div class="panel mb-4 space-y-3 p-5 text-base">
            <h4 class="font-semibold text-brand-brown">Corrections must be saved before resubmission</h4>
            <p class="leading-relaxed text-muted">Review OLOI's remarks, edit the checklist, and save your corrections in the proposal before submitting it again.</p>
            @can('edit-curriculum', [$record])
                <a class="button-primary" href="{{ route('curricula.edit', $record['id']) }}">Edit corrections</a>
            @endcan
        </div>
    @endif
    @if (($record['is_proposal'] ?? false) && empty($record['reviewed']))
        <p class="panel mb-4 p-5 text-base text-brand-brown">This proposal has unfinished changes. Open the editor, finish the checklist, and save a reviewed proposal before submitting.</p>
    @elseif ($approvalStatus === ApprovalStatus::DRAFT || ($approvalStatus === ApprovalStatus::RETURNED && ($record['is_proposal'] ?? false) && ($record['edit_count'] ?? 0) > ($record['returned_edit_count'] ?? 0)))
        @can('submit-curriculum', [$record])
            <form data-approval-action-form data-curriculum-label="{{ $record['label'] }}" data-is-proposal="{{ ($record['is_proposal'] ?? false) ? 'true' : 'false' }}" method="POST" action="{{ route('curricula.approval', $record['id']) }}">
                @csrf
                <input type="hidden" name="action" value="submit">
                <noscript>
                    <label class="mb-4 flex items-start gap-3">
                        <input type="checkbox" name="confirmed" value="1" required>
                        <span>I confirm submission to OLOI. Editing will be locked while this curriculum is For Approval.</span>
                    </label>
                </noscript>
                <x-ui.forms.field-error field="confirmed" />
                <button class="button-primary" type="submit">Submit to OLOI for approval</button>
            </form>
        @endcan
    @elseif (in_array($approvalStatus, [ApprovalStatus::SUBMITTED, ApprovalStatus::AWAITING_CHED], true))
        @can('curricula.approve')
            <div class="panel space-y-4 p-5">
                <form data-approval-action-form data-curriculum-label="{{ $record['label'] }}" data-is-proposal="{{ ($record['is_proposal'] ?? false) ? 'true' : 'false' }}" method="POST" action="{{ route('curricula.approval', $record['id']) }}" class="space-y-3">
                    @csrf
                    <label for="approval-remarks" class="text-base font-semibold text-brand-brown">OLOI review remarks</label>
                    <textarea id="approval-remarks" name="remarks" maxlength="2000" class="control mt-2 text-base leading-relaxed" rows="5" aria-describedby="approval-remarks-error" aria-invalid="{{ $errors->has('remarks') ? 'true' : 'false' }}">{{ old('remarks') }}</textarea>
                    <p id="approval-remarks-error" data-approval-remarks-error class="text-base font-semibold text-brand-brown" role="alert" @if(!$errors->has('remarks')) hidden @endif>{{ $errors->first('remarks') }}</p>
                    <p class="text-sm text-muted">Required when requesting corrections. Optional when approving. Saved remarks are visible to the Department Chair.</p>
                    <noscript>
                        <label class="mb-4 flex items-start gap-3">
                            <input type="checkbox" name="confirmed" value="1" required>
                            <span>I confirm applying the approval or return action selected below to this curriculum.</span>
                        </label>
                    </noscript>
                    <x-ui.forms.field-error field="confirmed" />
                    {{-- CHED is not a user: OLOI records CHED's decision (ApprovalService::DECISIONS). --}}
                    <div class="space-y-2">
                        <p class="text-sm font-semibold text-ink">Approve</p>
                        {{-- Only the approval that records CHED's decision uses it (ApprovalRequest); it prints on the Final Version. --}}
                        <div>
                            <label for="approval-ched-noted-on" class="field-label">Date CHED noted the contents</label>
                            <input id="approval-ched-noted-on" type="date" name="ched_noted_on" max="{{ now(config('curriculum.timezone'))->toDateString() }}" class="control" value="{{ old('ched_noted_on') }}" aria-describedby="approval-ched-noted-on-help approval-ched-noted-on-error" aria-invalid="{{ $errors->has('ched_noted_on') ? 'true' : 'false' }}" />
                            <p id="approval-ched-noted-on-help" class="mt-1 text-sm text-muted">Needed when recording CHED's approval.</p>
                            <p id="approval-ched-noted-on-error" data-approval-ched-error class="text-base font-semibold text-brand-brown" role="alert" @if(!$errors->has('ched_noted_on')) hidden @endif>{{ $errors->first('ched_noted_on') }}</p>
                        </div>
                        <div class="flex flex-wrap gap-3">
                            @if ($approvalStatus === ApprovalStatus::SUBMITTED)
                                <button class="button-primary" type="submit" name="action" value="approve-oloi">Approved by OLOI, waiting for CHED</button>
                                <button class="button-primary" type="submit" name="action" value="approve">Approved by OLOI and CHED</button>
                            @else
                                <button class="button-primary" type="submit" name="action" value="approve">Approved by CHED</button>
                            @endif
                        </div>
                    </div>
                    <div class="space-y-2">
                        <p class="text-sm font-semibold text-ink">Return to the Department Chair</p>
                        <div class="flex flex-wrap gap-3">
                            @if ($approvalStatus === ApprovalStatus::SUBMITTED)
                                <button class="button-secondary" type="submit" name="action" value="return-draft">Return for draft corrections</button>
                            @endif
                            <button class="button-secondary" type="submit" name="action" value="return-ched">Return for corrections in accordance with CHED</button>
                        </div>
                    </div>
                </form>
            </div>
        @endcan
    @endif
    </div>
    </div>
    @can('curricula.manage-review')
        @if ($approvalStatus !== ApprovalStatus::DRAFT && isset($record['review_token']))
            <details class="mt-5 border-t border-stone-200 pt-4">
                <summary class="cursor-pointer font-semibold text-brand-brown">Remove approval/status</summary>
                <form method="POST" action="{{ route('curricula.review.manage', $record['id']) }}" class="mt-4 space-y-3">
                    @csrf
                    <input type="hidden" name="action" value="reset-status" />
                    <input type="hidden" name="review_token" value="{{ $record['review_token'] }}" />
                    @include('curriculum.shared.catalog.partials.removal-filters')
                    <p class="text-muted">Reset this curriculum to Draft. Any active selection and approval date will be cleared. Its version number, subjects and remarks remain unchanged.</p>
                    <label class="flex items-start gap-2">
                        <input type="checkbox" name="confirmed" value="1" required />
                        <span>I confirm resetting this curriculum to Draft.</span>
                    </label>
                    <button type="submit" class="button-secondary text-brand-brown">Reset status to Draft</button>
                </form>
            </details>
        @endif
    @endcan
</section>
