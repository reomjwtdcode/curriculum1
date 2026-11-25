@use('App\Services\Curriculum\Access\Roles')
<main>
    <x-ui.layout.page-header
        title="Curriculum access"
        description="Manage who can create, review, and edit curricula. Select a user to update their role and program access."
        :count="$users->total()"
        :count-label="$users->total() === 1 ? 'user' : 'users'"
    />
    @if (session('curriculum-success'))
        <p class="alert alert-success mb-5" role="status">{{ session('curriculum-success') }}</p>
    @endif
    @if ($errors->any())
        <p class="alert alert-danger mb-5" role="alert">{{ $errors->first() }}</p>
    @endif
    @if ($ownLogin)
        @php
            // After a failed Add user, reopen the panel with what the Super Admin typed (never the password).
            $addingUser = old('form') === 'add-user';
            $newRole = $addingUser && array_key_exists((string) old('role'), $roles) ? old('role') : null;
        @endphp
        <details class="panel mb-6" @if ($addingUser) open @endif>
            <summary class="text-ink cursor-pointer px-5 py-4 font-semibold">Add user</summary>
            <form
                data-access-form
                method="POST"
                action="{{ route('curricula.access.users.store') }}"
                class="space-y-4 border-t border-stone-100 px-5 py-5"
            >
                @csrf
                <input type="hidden" name="form" value="add-user" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="field-label" for="new-user-name">Name</label>
                        <input class="control" id="new-user-name" name="name" type="text" maxlength="255" autocomplete="off" value="{{ $addingUser ? old('name') : '' }}" required />
                    </div>
                    <div>
                        <label class="field-label" for="new-user-email">Email</label>
                        <input class="control" id="new-user-email" name="email" type="email" maxlength="255" autocomplete="off" value="{{ $addingUser ? old('email') : '' }}" required />
                    </div>
                </div>
                @include ('curriculum.super-admin.access.role-fields', [
                    'idSuffix' => 'new', 'isNew' => true, 'moduleRole' => $newRole,
                    'selectedCollege' => $addingUser ? old('college') : null,
                    'selectedDepartment' => $addingUser ? old('department') : null,
                ])
                <div class="max-w-sm">
                    <label class="field-label" for="new-user-password">Temporary password</label>
                    {{-- Plain text so the Super Admin can read it back while passing it on; never shown again. --}}
                    <input class="control" id="new-user-password" name="temporary_password" type="text" minlength="8" autocomplete="off" spellcheck="false" required />
                    <p class="text-muted mt-1 text-xs">At least 8 characters. They will choose their own password at first sign-in.</p>
                </div>
                <div class="flex justify-end border-t border-stone-200 pt-4">
                    <button class="button-primary" type="submit">Create user</button>
                </div>
            </form>
        </details>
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
                    $moduleRole = $person->roles->pluck('name')->first(fn ($name) => array_key_exists($name, $roles));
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
                            @if ($ownLogin && $person->isDeactivated())
                                <span class="badge bg-stone-100 text-muted">Deactivated</span>
                            @endif
                            <span
                                @class (['badge', 'bg-clsu-yellow/20 text-brand-brown' => in_array($moduleRole, [Roles::SUPER_ADMIN, Roles::OAD_ADMIN], true), 'bg-cobra-green/10 text-cobra-green' => $moduleRole === Roles::CHAIR, 'bg-stone-100 text-muted' => !in_array($moduleRole, [Roles::SUPER_ADMIN, Roles::OAD_ADMIN, Roles::CHAIR], true)])
                                >{{ $moduleRole ?? 'No role' }}</span
                            >
                            <span
                                class="text-muted mt-1 block text-xs"
                                >{{ $moduleRole === Roles::CHAIR ? count($assigned).' assigned programs' : ($moduleRole ? 'All departments' : 'No access') }}</span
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
                        @include ('curriculum.super-admin.access.role-fields', ['idSuffix' => $person->id])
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
                    @if ($ownLogin && $person->id !== auth()->id())
                        {{-- Not on your own row: use Change password, and you cannot lock yourself out (MD/32). --}}
                        <div class="space-y-4 border-t border-stone-100 bg-stone-50/60 px-5 py-5">
                            <h3 class="field-label">Account</h3>
                            <form
                                method="POST"
                                action="{{ route('curricula.access.password', $person) }}"
                                class="flex flex-wrap items-end gap-3"
                            >
                                @csrf
                                @method ('PUT')
                                <div class="min-w-0 flex-1 basis-56">
                                    <label class="field-label" for="temporary-password-{{ $person->id }}">New temporary password</label>
                                    <input class="control" id="temporary-password-{{ $person->id }}" name="temporary_password" type="text" minlength="8" autocomplete="off" spellcheck="false" required />
                                </div>
                                <button class="button-secondary" type="submit">Reset password</button>
                            </form>
                            <p class="text-muted text-xs">They choose their own password at next sign-in, and their open sessions end.</p>
                            <form
                                method="POST"
                                action="{{ route('curricula.access.status', $person) }}"
                                @unless ($person->isDeactivated()) data-confirm-deactivate data-user-name="{{ $person->name }}" @endunless
                            >
                                @csrf
                                @method ('PUT')
                                <input type="hidden" name="active" value="{{ $person->isDeactivated() ? 1 : 0 }}" />
                                <button class="button-secondary" type="submit">{{ $person->isDeactivated() ? 'Reactivate account' : 'Deactivate account' }}</button>
                            </form>
                        </div>
                    @endif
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
                @foreach ($roles as $role => $description)
                    <div @class (['border-t border-stone-100 pt-4' => !$loop->first])>
                        <dt class="text-cobra-green font-semibold">{{ $role }}</dt>
                        <dd class="text-muted mt-1.5 leading-relaxed">{{ $description }}</dd>
                    </div>
                @endforeach
            </dl>
        </aside>
    </div>
    <div class="mt-6">{{ $users->links() }}</div>
</main>
