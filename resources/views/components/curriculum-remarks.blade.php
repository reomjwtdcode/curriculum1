@props (['remarks' => [], 'showEmpty' => false])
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
                    <p class="mb-2 text-sm font-medium text-slate-500">
                        {{ $remark['version'] === null ? 'Proposal review' : 'Version '.$remark['version'] }}
                        @if ($remark['at']) &middot;{{ \Illuminate\Support\Carbon::parse($remark['at'])->timezone(config('app.timezone'))->format('M j, Y g:i A T') }}@endif
                    </p>
                    <p class="text-base leading-relaxed break-words text-slate-800"><span class="whitespace-pre-wrap">{{ $remark['text'] }}</span></p>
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
        <p class="mt-3 text-base leading-relaxed text-slate-500">No OLOI remarks have been saved for this curriculum yet.</p>
    </section>
@endif
