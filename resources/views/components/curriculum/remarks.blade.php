@props (['remarks' => [], 'showEmpty' => false, 'manageCurriculum' => null, 'filterState' => []])
@if ($remarks)
    <section
        class="border-clsu-gold/40 bg-clsu-yellow/10 my-5 rounded-xl border p-5 sm:p-6"
        aria-label="OLOI remarks"
    >
        <h3 class="text-brand-brown text-lg font-semibold">OLOI remarks</h3>
        <div class="mt-4 space-y-4">
            @foreach ($remarks as $remark)
                <div
                    class="border-clsu-gold/20 rounded-lg border bg-white p-4 sm:p-5"
                >
                    <p class="mb-2 text-sm font-medium text-muted">
                        {{ $remark['version'] === null ? 'Proposal review' : 'Version '.$remark['version'] }}
                        @if ($remark['at']) &middot;{{ \Illuminate\Support\Carbon::parse($remark['at'])->timezone(config('app.timezone'))->format('M j, Y g:i A T') }}@endif
                        @if (\App\Services\Curriculum\Approval\ApprovalStatus::returnReasonText($remark['return_reason'] ?? null))
                            &middot; {{ \App\Services\Curriculum\Approval\ApprovalStatus::returnReasonText($remark['return_reason']) }}
                        @endif
                    </p>
                    <p class="text-base leading-relaxed break-words text-ink"><span class="whitespace-pre-wrap">{{ $remark['text'] }}</span></p>
                    @if ($manageCurriculum && isset($remark['record_id'], $remark['review_token']))
                        @can('curricula.manage-review')
                            <details class="mt-3">
                                <summary class="cursor-pointer text-sm font-semibold text-brand-brown">Delete remark</summary>
                                <form method="POST" action="{{ route('curricula.review.manage', $remark['record_id']) }}" class="mt-3 space-y-3">
                                    @csrf
                                    <input type="hidden" name="action" value="delete-remark" />
                                    <input type="hidden" name="review_token" value="{{ $remark['review_token'] }}" />
                                    <input type="hidden" name="remark_key" value="{{ $remark['remark_key'] }}" />
                                    <input type="hidden" name="catalog_curriculum" value="{{ $manageCurriculum }}" />
                                    @include('curriculum.shared.catalog.partials.removal-filters', ['state' => $filterState])
                                    <label class="flex items-start gap-2 text-sm">
                                        <input type="checkbox" name="confirmed" value="1" required />
                                        <span>Delete this remark from the curriculum and its displayed review history.</span>
                                    </label>
                                    <button type="submit" class="button-secondary text-brand-brown">Confirm delete remark</button>
                                </form>
                            </details>
                        @endcan
                    @endif
                </div>
            @endforeach
        </div>
    </section>
@elseif ($showEmpty)
    <section
        class="my-5 rounded-xl border border-stone-200 bg-white p-5 sm:p-6"
        aria-label="OLOI remarks"
    >
        <h3 class="text-cobra-green text-lg font-semibold">OLOI remarks</h3>
        <p class="mt-3 text-base leading-relaxed text-muted">No OLOI remarks have been saved for this curriculum yet.</p>
    </section>
@endif
