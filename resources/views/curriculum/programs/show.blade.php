<main class="mx-auto max-w-4xl space-y-6 px-5 py-8 sm:px-9">
    <a href="{{ route('curricula.programs') }}" class="text-cobra-green text-sm"
        >&larr; Program requests</a
    >
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">{{ $programRequest ? 'Program request' : 'Department Chair' }}</p>
            <h1 class="text-cobra-green mt-2 text-3xl font-semibold">
                {{ $programRequest?->name ?? 'Propose a new program' }}
            </h1>
            <p class="mt-3 text-sm leading-relaxed text-slate-500">Save a draft, then submit it to OLOI. Program approval comes before curriculum creation and its separate review.</p>
        </div>
        @if ($programRequest)
            <x-curriculum-status :status="$programRequest->status" />
        @endif
    </header>
    @if (session('program-message'))
        <p role="status" class="bg-cobra-green/10 text-cobra-green rounded-xl p-4 text-sm">{{ session('program-message') }}</p>
    @endif
    @if ($errors->any())
        <div
            role="alert"
            class="border-clsu-gold/40 bg-clsu-yellow/10 text-brand-brown rounded-xl border p-5 text-sm"
        >
            <p class="font-semibold">Check the request before continuing.</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($canEditProgram)
        <form
            data-program-details
            data-saved-program="{{ json_encode($programRequest ? ['college' => $programRequest->college_key, 'name' => $programRequest->name, 'checklist_structure' => $programRequest->checklist_structure, 'majors' => array_column($programRequest->majorFields(), 'name')] : []) }}"
            method="POST"
            action="{{ $programRequest ? route('curricula.programs.update', $programRequest->id) : route('curricula.programs.store') }}"
            class="panel space-y-5 p-6 sm:p-8"
        >
            @csrf
            @if ($programRequest)
                @method ('PUT')
                <input
                    type="hidden"
                    name="revision"
                    value="{{ $programRequest->edit_count }}"
                />
            @endif
            <h2 class="text-lg font-semibold">Program details</h2>
            <div>
                <label for="program-college" class="field-label"
                    >College (required)</label
                >
                <select
                    id="program-college"
                    name="college"
                    class="control"
                    required
                >
                    <option value="">Choose your college</option>
                    @foreach ($collegeChoices as $college)
                        <option
                            value="{{ $college['id'] }}"
                            @selected (old('college', $programRequest?->college_key ?? (count($collegeChoices) === 1 ? $collegeChoices[0]['id'] : '')) === $college['id'])
                        >
                            {{ $college['name'] }}
                        </option>
                    @endforeach
                </select>
                <x-field-error field="college" />
            </div>
            <div>
                <label for="program-name" class="field-label"
                    >Full program name (required)</label
                >
                <input
                    id="program-name"
                    pattern="[\p{L}\p{M} ]+"
                    title="Use letters and spaces only; no numbers or special characters."
                    name="name"
                    class="control"
                    required
                    maxlength="100"
                    value="{{ old('name', $programRequest?->name) }}"
                    placeholder="e.g. Bachelor of Science in Data Science"
                />
                <p class="mt-2 text-xs text-slate-500">Letters and spaces only. No numbers or special characters.</p>
                <x-field-error field="name" />
            </div>
            <div>
                <label for="checklist-structure" class="field-label"
                    >How are the checklists organized?</label
                >
                <select
                    id="checklist-structure"
                    name="checklist_structure"
                    class="control"
                    required
                >
                    <option
                        value="separate"
                        @selected (old('checklist_structure', $programRequest?->checklist_structure ?? 'separate') === 'separate')
                    >
                        Separate checklist per major
                    </option>
                    <option
                        value="shared"
                        @selected (old('checklist_structure', $programRequest?->checklist_structure) === 'shared')
                    >
                        Shared checklist with specialization choices
                    </option>
                </select>
                <p class="mt-2 text-sm text-slate-500">Separate: each major has its own subjects, approval and versions. Shared: one checklist contains common subjects and elective slots, with choices grouped by major or specialization.</p>
                <x-field-error field="checklist_structure" />
            </div>
            @include ('curriculum.programs.partials.majors')
            <button type="submit" class="button-primary">
                Save program draft
            </button>
        </form>
    @elseif ($programRequest)
        <section class="panel space-y-3 p-6">
            <h2 class="text-lg font-semibold">Program details</h2>
            <p class="text-cobra-green text-sm">{{ $programRequest->checklist_structure === 'shared' ? 'Shared checklist with specialization choices' : 'Separate checklist per major' }}</p>
            <p>{{ $colleges->get($programRequest->college_key)['name'] ?? '' }}</p>
            <div>
                <p class="text-sm font-medium">Majors / Tracks</p>
                <ul class="mt-2 flex flex-wrap gap-2">
                    @forelse ($programRequest->majors as $major)
                        <li
                            class="bg-cobra-green/10 text-cobra-green rounded-lg px-3 py-2 text-sm"
                        >
                            {{ $major->name }}
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">
                            No majors specified
                        </li>
                    @endforelse
                </ul>
            </div>
            @if ($programRequest->status === 'submitted')
                <p class="text-brand-brown text-sm">For Approval: editing is locked while OLOI reviews this request.</p>
            @elseif ($programRequest->status === 'approved')
                <p class="text-cobra-green text-sm">Approved. This program is now available in curriculum entry for Chairs assigned to this college.</p>
                @can ('curricula.create')
                    <a
                        href="{{ route('curricula.create') }}"
                        class="button-primary"
                        >Create curriculum</a
                    >
                @endcan
            @endif
        </section>
    @endif
    @if ($programRequest)
        @include ('curriculum.programs.partials.review')
        <section
            class="panel space-y-4 p-6"
            aria-label="Review history and remarks"
        >
            <h2 class="text-cobra-green text-lg font-semibold">
                Review history and remarks
            </h2>
            @forelse (array_reverse($programRequest->history) as $decision)
                <article class="rounded-xl border border-stone-200 p-4">
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <x-curriculum-status :status="$decision['to']" />
                        <time
                            class="text-xs text-slate-500"
                            >{{ \Carbon\Carbon::parse($decision['at'])->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</time
                        >
                    </div>
                    @if ($decision['remarks'])
                        <p class="mt-4 text-base leading-relaxed whitespace-pre-wrap">{{ $decision['remarks'] }}</p>
                    @endif
                </article>
            @empty
                <p class="text-sm text-slate-500">No submission or review decisions yet.</p>
            @endforelse
        </section>
    @endif
</main>
