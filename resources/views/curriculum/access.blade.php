<main class="mx-auto max-w-4xl px-5 py-10">
    <a href="{{ route('curricula.index') }}" class="text-sm text-cobra-green">Back to curricula</a>
    <h1 class="mt-5 text-3xl font-semibold">Curriculum access</h1>
    <p class="mt-3 text-sm text-slate-600">Assign one module role per user. Department Chairs can access only the selected program/major entries. CAIS will eventually provide these assignments.</p>
    @if (session('access-saved'))
        <p class="mt-4 text-cobra-green" role="status">{{ session('access-saved') }}</p>
    @endif
    @if ($errors->any())
        <p class="mt-4 text-brand-brown" role="alert">{{ $errors->first() }}</p>
    @endif
    @foreach ($users as $person)
        <details class="panel mt-5 p-5">
            <summary class="cursor-pointer font-semibold">{{ $person->name }} <span class="text-sm font-normal text-slate-500">{{ $person->email }}</span></summary>
            <form method="POST" action="{{ route('curricula.access.update', $person) }}" class="mt-4 space-y-4">
                @csrf
                @method('PUT')
                <label class="field-label" for="role-{{ $person->id }}">Module role</label>
                <select class="control" id="role-{{ $person->id }}" name="role" required>
                    <option value="">Choose a role</option>
                    @foreach ($roles as $role)
                        <option @selected($person->hasRole($role))>{{ $role }}</option>
                    @endforeach
                </select>
                <fieldset class="max-h-64 space-y-2 overflow-y-auto rounded-lg border border-stone-200 p-4">
                    <legend class="field-label">Assigned programs (Department Chairs only)</legend>
                    @php($assigned = $person->curriculumPrograms->pluck('program_key')->all())
                    @foreach ($programs as $program)
                        <label class="flex items-start gap-3 text-sm">
                            <input type="checkbox" name="programs[]" value="{{ $program['id'] }}" @checked(in_array($program['id'], $assigned, true))>
                            <span>{{ $program['name'] }}</span>
                        </label>
                    @endforeach
                </fieldset>
                <button class="button-primary" type="submit">Save access</button>
            </form>
        </details>
    @endforeach
    <div class="mt-6">{{ $users->links() }}</div>
</main>
