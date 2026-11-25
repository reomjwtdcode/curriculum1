@use('App\Services\Curriculum\Access\Roles')
{{--
    The role, its help line and the Department Chair's college and department (Manage access). Used by each user's row
    and by Add user (MD/32); public/js/access/access-page.js drives it inside any [data-access-form].
    Needs: $idSuffix, $moduleRole, $selectedCollege, $selectedDepartment, optional $isNew; plus the page's $roles,
    $colleges, $departments, $programs.
--}}
<div class="max-w-sm">
    <label
        class="field-label"
        for="role-{{ $idSuffix }}"
        >Module role</label
    >
    <select
        class="control"
        id="role-{{ $idSuffix }}"
        name="role"
        required
    >
        <option value="">Choose a role</option>
        @foreach ($roles as $role => $description)
            <option value="{{ $role }}" data-description="{{ $description }}" @selected ($moduleRole === $role)>
                {{ $role }}
            </option>
        @endforeach
    </select>
</div>
<p data-role-scope class="text-muted text-sm leading-relaxed" role="status">{{ $moduleRole !== null ? $roles[$moduleRole] : 'Choose a module role.' }}</p>
<fieldset
    data-program-assignments
    @disabled ($moduleRole !== Roles::CHAIR)
    @if ($moduleRole !== Roles::CHAIR) hidden @endif
    class="rounded-xl border border-stone-200 bg-white p-4"
>
    <legend class="field-label px-1">
        Department access
    </legend>
    <label
        for="college-{{ $idSuffix }}"
        class="field-label"
        >Assigned college</label
    >
    <select
        id="college-{{ $idSuffix }}"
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
        for="department-{{ $idSuffix }}"
        class="field-label mt-4"
        >Assigned department</label
    >
    <select
        id="department-{{ $idSuffix }}"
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
    @if (!($isNew ?? false) && $moduleRole === Roles::CHAIR && !$selectedDepartment)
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
