@use('App\Services\Curriculum\Approval\ApprovalStatus')
<main class="max-w-4xl space-y-6">
    <x-ui.layout.page-header
        :title="$programRequest?->name ?? 'Propose a new program'"
        description="Save a draft, then submit it to OLOI. Program approval comes before curriculum creation and its separate review."
        :back="route('curricula.programs')"
        back-label="Program requests"
    >
        @if ($programRequest)
            <x-slot:actions>
                <x-curriculum.status :status="$programRequest->status" />
            </x-slot:actions>
        @endif
    </x-ui.layout.page-header>
    @if (session('curriculum-success'))
        <p role="status" class="alert alert-success">{{ session('curriculum-success') }}</p>
    @endif
    @if ($errors->any())
        <div
            role="alert"
            class="alert alert-danger"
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
                <x-ui.forms.field-error field="college" />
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
                <p class="mt-2 text-xs text-muted">Letters and spaces only. No numbers or special characters.</p>
                <x-ui.forms.field-error field="name" />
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
                <p class="mt-2 text-sm text-muted">Separate: each major has its own subjects, approval and versions. Shared: one checklist contains common subjects and elective slots, with choices grouped by major or specialization.</p>
                <x-ui.forms.field-error field="checklist_structure" />
            </div>
            @include ('curriculum.shared.programs.partials.majors')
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
                        <li class="text-sm text-muted">
                            No majors specified
                        </li>
                    @endforelse
                </ul>
            </div>
            @if ($programRequest->status === ApprovalStatus::SUBMITTED)
                <p class="text-brand-brown text-sm">For Approval: editing is locked while OLOI reviews this request.</p>
            @elseif ($programRequest->status === ApprovalStatus::APPROVED)
                @if ($owningDepartment)
                    <p class="text-cobra-green text-sm">Approved. Chairs of {{ $owningDepartment['name'] }} can now create curricula for this program.</p>
                @else
                    <p class="text-brand-brown text-sm">Approved. Admin must set the owning department before Department Chairs can create curricula for it.</p>
                @endif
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
        @include ('curriculum.shared.programs.partials.department')
        @include ('curriculum.shared.programs.partials.review')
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
                        <x-curriculum.status :status="$decision['to']" />
                        <time
                            class="text-xs text-muted"
                            >{{ \Carbon\Carbon::parse($decision['at'])->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</time
                        >
                    </div>
                    @if ($decision['remarks'])
                        <p class="mt-4 text-base leading-relaxed whitespace-pre-wrap">{{ $decision['remarks'] }}</p>
                    @endif
                </article>
            @empty
                <p class="text-sm text-muted">No submission or review decisions yet.</p>
            @endforelse
        </section>
    @endif
</main>
