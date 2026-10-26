<main class="mx-auto max-w-6xl px-5 py-8 sm:px-9 sm:py-10">
    <a
        href="{{ route('curricula.index') }}"
        class="hover:text-cobra-green inline-flex items-center gap-2 text-sm text-slate-500"
    >
        <span aria-hidden="true">&larr;</span> Back to curricula
    </a>
    <header class="mt-7 mb-8 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Administration</p>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight text-slate-900"
            >
                Curriculum access
            </h1>
            <p class="mt-3 max-w-xl text-sm leading-relaxed text-slate-500">Manage who can create, review, and edit curricula. Select a user to update their role and program access.</p>
        </div>
        <span
            class="rounded-full border border-stone-200 bg-white px-4 py-2 text-sm text-slate-600"
            >{{ $users->total() }} users</span
        >
    </header>
    @if (session('access-saved'))
        <p class="border-clsu-green/20 bg-clsu-green/5 text-cobra-green mb-5 rounded-xl border px-5 py-4 text-sm" role="status">{{ session('access-saved') }}</p>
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
                <h2
                    id="access-users-heading"
                    class="font-semibold text-slate-800"
                >
                    Users &amp; permissions
                </h2>
                <span class="text-xs text-slate-400">Select to edit</span>
            </div>
            @forelse ($users as $person)
                @php
                    $moduleRole = $person->roles->pluck('name')->first(fn ($name) => in_array($name, $roles, true));
                    $assigned = $person->curriculumPrograms->pluck('program_key')->all();
                    $assignedColleges = collect($programs)->whereIn('id', $assigned)->pluck('college_id')->unique();
                    $selectedCollege = $assignedColleges->count() === 1 ? $assignedColleges->first() : null;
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
                                class="block text-sm font-semibold text-slate-800"
                                >{{ $person->name }}</span
                            >
                            <span
                                class="mt-1 block text-xs break-all text-slate-400"
                                >{{ $person->email }}</span
                            >
                        </span>
                        <span class="text-right">
                            <span
                                @class (['badge', 'bg-clsu-yellow/20 text-brand-brown' => $moduleRole === 'ADMIN', 'bg-cobra-green/10 text-cobra-green' => $moduleRole === 'Department Chair', 'bg-stone-100 text-slate-600' => !in_array($moduleRole, ['ADMIN', 'Department Chair'], true)])
                                >{{ $moduleRole ?? 'No role' }}</span
                            >
                            <span
                                class="mt-1 block text-xs text-slate-400"
                                >{{ $moduleRole === 'Department Chair' ? count($assigned).' assigned programs' : ($moduleRole ? 'All departments' : 'No access') }}</span
                            >
                        </span>
                        <svg class="access-chevron ml-1 h-4 w-4 shrink-0 text-slate-400 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m9 5 7 7-7 7" /></svg>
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
                        <p data-role-scope class="text-sm leading-relaxed text-slate-500" role="status">{{ $person->hasRole('ADMIN') ? 'ADMIN can view approved curricula across all colleges and departments. No program assignments are needed.' : ($person->hasRole('OLOI') ? 'OLOI can view and review curricula across all colleges and departments. No program assignments are needed.' : 'Department Chairs can access only their assigned programs.') }}</p>
                        <fieldset
                            data-program-assignments
                            @disabled (!$person->hasRole('Department Chair'))
                            @if (!$person->hasRole('Department Chair')) hidden @endif
                            class="rounded-xl border border-stone-200 bg-white p-4"
                        >
                            <legend class="field-label px-1">
                                College access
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
                            <p class="mt-3 text-sm text-slate-500">Chairs from any department in this college can access all its programs and majors. Saving replaces previous program assignments.</p>
                            <div
                                class="mt-3 max-h-64 overflow-y-auto"
                                data-college-programs
                            >
                                @foreach ($programs as $program)
                                    <p data-program-college="{{ $program['college_id'] }}" @if ($selectedCollege !== $program['college_id']) hidden @endif class="py-2 text-sm text-slate-600">{{ $program['name'] }}</p>
                                @endforeach
                            </div>
                        </fieldset>
                        <div
                            class="flex flex-wrap items-center justify-between gap-3 border-t border-stone-200 pt-4"
                        >
                            <span class="text-xs text-slate-400"
                                >Changes take effect after saving.</span
                            >
                            <button class="button-primary" type="submit">
                                Save access
                            </button>
                        </div>
                    </form>
                </details>
            @empty
                <p class="px-5 py-10 text-center text-sm text-slate-500">No users available.</p>
            @endforelse
        </section>
        <aside class="panel p-5" aria-labelledby="access-guide-heading">
            <h2 id="access-guide-heading" class="font-semibold text-slate-800">
                Role guide
            </h2>
            <p class="mt-2 text-xs leading-relaxed text-slate-500">Each role has a different responsibility.</p>
            <dl class="mt-5 space-y-5 text-sm">
                <div>
                    <dt class="text-cobra-green font-semibold">ADMIN</dt>
                    <dd class="mt-1.5 leading-relaxed text-slate-500">
                        Views approved curricula across all departments. Edits
                        go to OLOI for approval.
                    </dd>
                </div>
                <div class="border-t border-stone-100 pt-4">
                    <dt class="text-cobra-green font-semibold">
                        Department Chair
                    </dt>
                    <dd class="mt-1.5 leading-relaxed text-slate-500">
                        Creates and submits curricula for all programs and
                        majors within their assigned college.
                    </dd>
                </div>
                <div class="border-t border-stone-100 pt-4">
                    <dt class="text-cobra-green font-semibold">OLOI</dt>
                    <dd class="mt-1.5 leading-relaxed text-slate-500">
                        Reviews all departments. Approves or returns submissions
                        with remarks.
                    </dd>
                </div>
            </dl>
        </aside>
    </div>
    <div class="mt-6">{{ $users->links() }}</div>
</main>
