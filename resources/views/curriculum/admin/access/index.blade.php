<main class="mx-auto max-w-6xl px-5 py-8 sm:px-9 sm:py-10">
    <a
        href="{{ route('curricula.index') }}"
        class="hover:text-cobra-green text-muted inline-flex items-center gap-2 text-sm"
    >
        <span aria-hidden="true">&larr;</span> Back to curricula
    </a>
    <header class="mt-7 mb-8 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-ink mt-2 text-3xl font-semibold tracking-tight">
                Curriculum access
            </h1>
            <p class="text-muted mt-3 max-w-xl text-sm leading-relaxed">Manage who can create, review, and edit curricula. Select a user to update their role and program access.</p>
        </div>
        <span
            class="text-muted rounded-full border border-stone-200 bg-white px-4 py-2 text-sm"
            >{{ $users->total() }} users</span
        >
    </header>
    @if (session('curriculum-success'))
        <p class="border-clsu-green/20 bg-clsu-green/5 text-cobra-green mb-5 rounded-xl border px-5 py-4 text-sm" role="status">{{ session('curriculum-success') }}</p>
    @endif
    @if ($errors->any())
        <p class="border-clsu-gold/30 bg-clsu-yellow/10 text-brand-brown mb-5 rounded-xl border px-5 py-4 text-sm" role="alert">{{ $errors->first() }}</p>
    @endif
    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_280px]">
        <section
            class="panel overflow-hidden"
            aria-labelledby="access-users-heading"
        >
            <div
                class="flex items-center justify-between gap-3 border-b border-stone-100 px-5 py-4"
            >
                <h2 id="access-users-heading" class="text-ink font-semibold">
                    Users &amp; permissions
                </h2>
                <span class="text-muted text-xs">Select to edit</span>
            </div>
            @forelse ($users as $person)
                @php
                    $moduleRole = $person->roles->pluck('name')->first(fn ($name) => in_array($name, $roles, true));
                    $assigned = $person->curriculumPrograms->pluck('program_key')->all();
                    $assignedColleges = collect($programs)->whereIn('id', $assigned)->pluck('college_id')->unique();
                    $selectedCollege = $assignedColleges->count() === 1 ? $assignedColleges->first() : null;
                    $selectedDepartment = $person->curriculum_department_key;
                    $selectedCollege = collect($departments)->firstWhere('id', $selectedDepartment)['college_id'] ?? $selectedCollege;
                @endphp
                <details
                    class="access-user border-b border-stone-100 last:border-b-0"
                >
                    <summary
                        class="focus-visible:outline-clsu-green flex cursor-pointer list-none flex-wrap items-center gap-3 px-5 py-5 transition hover:bg-stone-50 focus-visible:outline-2"
                    >
                        <span
                            class="bg-cobra-green/5 text-cobra-green flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold"
                            aria-hidden="true"
                            >{{ mb_strtoupper(mb_substr($person->name, 0, 1)) }}</span
                        >
                        <span class="min-w-0 flex-1 basis-40">
                            <span
                                class="text-ink block text-sm font-semibold"
                                >{{ $person->name }}</span
                            >
                            <span
                                class="text-muted mt-1 block text-xs break-all"
                                >{{ $person->email }}</span
                            >
                        </span>
                        <span class="text-right">
                            <span
                                @class (['badge', 'bg-clsu-yellow/20 text-brand-brown' => $moduleRole === 'ADMIN', 'bg-cobra-green/10 text-cobra-green' => $moduleRole === 'Department Chair', 'bg-stone-100 text-muted' => !in_array($moduleRole, ['ADMIN', 'Department Chair'], true)])
                                >{{ $moduleRole ?? 'No role' }}</span
                            >
                            <span
                                class="text-muted mt-1 block text-xs"
                                >{{ $moduleRole === 'Department Chair' ? count($assigned).' assigned programs' : ($moduleRole ? 'All departments' : 'No access') }}</span
                            >
                        </span>
                        <svg class="access-chevron text-muted ml-1 h-4 w-4 shrink-0 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m9 5 7 7-7 7" /></svg>
                    </summary>
                    <form
                        data-access-form
                        method="POST"
                        action="{{ route('curricula.access.update', $person) }}"
                        class="space-y-4 border-t border-stone-100 bg-stone-50/60 px-5 py-5"
                    >
                        @csrf
                        @method ('PUT')
                        <div class="max-w-sm">
                            <label
                                class="field-label"
                                for="role-{{ $person->id }}"
                                >Module role</label
                            >
                            <select
                                class="control"
                                id="role-{{ $person->id }}"
                                name="role"
                                required
                            >
                                <option value="">Choose a role</option>
                                @foreach ($roles as $role)
                                    <option @selected ($person->hasRole($role))>
                                        {{ $role }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <p data-role-scope class="text-muted text-sm leading-relaxed" role="status">{{ $person->hasRole('ADMIN') ? 'ADMIN can view approved curricula across all colleges and departments. No program assignments are needed.' : ($person->hasRole('OLOI') ? 'OLOI can view and review curricula across all colleges and departments. No program assignments are needed.' : 'Department Chairs can access only their assigned programs.') }}</p>
                        <fieldset
                            data-program-assignments
                            @disabled (!$person->hasRole('Department Chair'))
                            @if (!$person->hasRole('Department Chair')) hidden @endif
                            class="rounded-xl border border-stone-200 bg-white p-4"
                        >
                            <legend class="field-label px-1">
                                Department access
                            </legend>
                            <label
                                for="college-{{ $person->id }}"
                                class="field-label"
                                >Assigned college</label
                            >
                            <select
                                id="college-{{ $person->id }}"
                                name="college"
                                data-college-select
                                class="control"
                            >
                                <option value="">Choose a college</option>
                                @foreach ($colleges as $college)
                                    <option
                                        value="{{ $college['id'] }}"
                                        @selected ($selectedCollege === $college['id'])
                                    >
                                        {{ $college['name'] }}
                                    </option>
                                @endforeach
                            </select>
                            <label
                                for="department-{{ $person->id }}"
                                class="field-label mt-4"
                                >Assigned department</label
                            >
                            <select
                                id="department-{{ $person->id }}"
                                name="department"
                                data-department-select
                                class="control"
                            >
                                <option value="">Choose a department</option>
                                @foreach ($departments as $department)
                                    <option
                                        value="{{ $department['id'] }}"
                                        data-college="{{ $department['college_id'] }}"
                                        @selected ($selectedDepartment === $department['id'])
                                        @disabled ($selectedCollege !== $department['college_id'])
                                        @if ($selectedCollege !== $department['college_id']) hidden @endif
                                    >
                                        {{ $department['name'] }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="text-muted mt-3 text-sm">Access includes primary and supporting programs and their majors. Saving replaces previous program assignments.</p>
                            @if ($moduleRole === 'Department Chair' && !$selectedDepartment)
                                <p class="text-muted mt-3 text-sm">Existing program access is retained until you select a department and save.</p>
                            @endif
                            <p data-no-programs class="text-muted mt-3 text-sm" hidden>No programs are linked to this department. Saving grants no program access.</p>
                            <div
                                class="mt-3 max-h-64 overflow-y-auto"
                                data-college-programs
                            >
                                @foreach ($programs as $program)
                                    <p data-program-departments="{{ json_encode(array_column($program['departments'] ?? [], 'id')) }}" @if (!in_array($selectedDepartment, array_column($program['departments'] ?? [], 'id'), true)) hidden @endif class="text-muted py-2 text-sm">{{ $program['name'] }}</p>
                                @endforeach
                            </div>
                        </fieldset>
                        <div
                            class="flex flex-wrap items-center justify-between gap-3 border-t border-stone-200 pt-4"
                        >
                            <span class="text-muted text-xs"
                                >Changes take effect after saving.</span
                            >
                            <button class="button-primary" type="submit">
                                Save access
                            </button>
                        </div>
                    </form>
                </details>
            @empty
                <p class="text-muted px-5 py-10 text-center text-sm">No users available.</p>
            @endforelse
        </section>
        <aside class="panel p-5" aria-labelledby="access-guide-heading">
            <h2 id="access-guide-heading" class="text-ink font-semibold">
                Role guide
            </h2>
            <p class="text-muted mt-2 text-xs leading-relaxed">Each role has a different responsibility.</p>
            <dl class="mt-5 space-y-5 text-sm">
                <div>
                    <dt class="text-cobra-green font-semibold">ADMIN</dt>
                    <dd class="text-muted mt-1.5 leading-relaxed">
                        Views approved curricula across all departments. Edits
                        go to OLOI for approval.
                    </dd>
                </div>
                <div class="border-t border-stone-100 pt-4">
                    <dt class="text-cobra-green font-semibold">
                        Department Chair
                    </dt>
                    <dd class="text-muted mt-1.5 leading-relaxed">
                        Creates and submits curricula for primary and supporting
                        programs and majors linked to their assigned department.
                    </dd>
                </div>
                <div class="border-t border-stone-100 pt-4">
                    <dt class="text-cobra-green font-semibold">OLOI</dt>
                    <dd class="text-muted mt-1.5 leading-relaxed">
                        Reviews all departments. Approves or returns submissions
                        with remarks.
                    </dd>
                </div>
            </dl>
        </aside>
    </div>
    <div class="mt-6">{{ $users->links() }}</div>
</main>
