<section class="panel space-y-3 p-6" aria-labelledby="owning-department-heading">
    <h2 id="owning-department-heading" class="text-lg font-semibold">Owning department</h2>
    @if ($canSetDepartment)
        <form
            method="POST"
            action="{{ route('curricula.programs.department', $programRequest->id) }}"
            class="flex flex-wrap items-end gap-3"
        >
            @csrf
            @method ('PUT')
            <div class="min-w-64 flex-1">
                <label for="program-department" class="sr-only">Owning department</label>
                <select id="program-department" name="department" class="control" required>
                    <option value="">Choose a department</option>
                    @foreach ($departmentChoices as $department)
                        <option
                            value="{{ $department['id'] }}"
                            @selected (old('department', $owningDepartment['id'] ?? '') === $department['id'])
                        >
                            {{ $department['name'] }}
                        </option>
                    @endforeach
                </select>
                <x-ui.forms.field-error field="department" />
            </div>
            <button type="submit" class="button-primary">Save department</button>
        </form>
    @else
        <p>{{ $owningDepartment['name'] ?? 'No department yet' }}</p>
    @endif
    <p class="text-sm text-muted">Chairs of this department can create curricula for this program once it is approved.</p>
</section>
