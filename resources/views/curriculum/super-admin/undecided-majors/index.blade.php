{{-- The Super Admin picks, per program, the major whose curriculum students without a major follow (UndecidedMajors). --}}
<main>
    <x-ui.layout.page-header
        title="Students without a major"
        description="For programs whose students choose a major later, pick the major whose curriculum they follow until they choose."
    />
    @if (session('curriculum-success'))
        <p class="alert alert-success mb-5" role="status">{{ session('curriculum-success') }}</p>
    @endif
    @if ($errors->any())
        <p class="alert alert-danger mb-5" role="alert">{{ $errors->first() }}</p>
    @endif
    @forelse ($programs as $program)
        <form
            method="POST"
            action="{{ route('curricula.undecided-majors.update', $program['course_id']) }}"
            class="panel mb-4 space-y-4 px-5 py-5"
        >
            @csrf
            @method ('PUT')
            <h2 class="text-ink text-base font-semibold">{{ $program['program'] }}</h2>
            <div>
                <label class="field-label" for="undecided-major-{{ $program['course_id'] }}">Students without a major follow</label>
                <select class="control" id="undecided-major-{{ $program['course_id'] }}" name="major_id">
                    <option value="">None: students without a major get no curriculum</option>
                    @foreach ($program['majors'] as $majorId => $majorName)
                        <option value="{{ $majorId }}" @selected ($program['chosen'] === $majorId)>{{ $majorName }}</option>
                    @endforeach
                </select>
            </div>
            <p class="text-sm text-stone-600">
                Students without a major get: <strong>{{ $program['gets'] ?? 'Nothing usable yet' }}</strong>
            </p>
            <button class="button-primary" type="submit">Save</button>
        </form>
    @empty
        <p class="panel px-5 py-5 text-sm text-stone-600">No program has curricula for more than one major.</p>
    @endforelse
</main>
