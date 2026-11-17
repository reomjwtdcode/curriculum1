@use('App\Services\Curriculum\Approval\ApprovalStatus')
@if ($canEditProgram && ($programRequest->status === ApprovalStatus::DRAFT || $programRequest->edit_count > $programRequest->returned_edit_count))
    <form data-approval-action-form data-program-request="true" data-curriculum-label="{{ $programRequest->name }}" method="POST" action="{{ route('curricula.programs.review', $programRequest->id) }}" class="panel space-y-4 p-6">
        @csrf
        <input type="hidden" name="action" value="submit">
        <input type="hidden" name="revision" value="{{ $programRequest->edit_count }}">
        <h2 class="text-lg font-semibold">Ready for review?</h2>
        <p class="text-sm text-muted">Submit the saved program details above. Save any changes before submitting.</p>
        <noscript><label><input type="checkbox" name="confirmed" value="1" required> I confirm submitting this program to OLOI.</label></noscript>
        <button type="submit" class="button-primary">Submit program to OLOI</button>
    </form>
@elseif ($canEditProgram && $programRequest->status === ApprovalStatus::RETURNED)
    <p class="rounded-xl border border-clsu-gold/40 bg-clsu-yellow/10 p-5 text-sm text-brand-brown">Read OLOI's remarks, save your corrections, then submit this program again.</p>
@elseif ($programRequest->status === ApprovalStatus::SUBMITTED && auth()->user()->can('curricula.approve'))
    <form data-approval-action-form data-program-request="true" data-curriculum-label="{{ $programRequest->name }}" method="POST" action="{{ route('curricula.programs.review', $programRequest->id) }}" class="panel space-y-5 p-6 sm:p-8">
        @csrf
        <input type="hidden" name="revision" value="{{ $programRequest->edit_count }}">
        <h2 class="text-lg font-semibold text-cobra-green">OLOI program review</h2>
        <p class="text-sm leading-relaxed text-muted">To approve, confirm the matching CAIS program below. If it is not listed, it must first be registered in CAIS and mapped to this college. You can still return this request with remarks.</p>
        <div>
            <label for="program-course" class="field-label">Matching CAIS program (required for approval)</label>
            <select id="program-course" name="course_id" class="control">
                <option value="">Choose the matching program</option>
                @foreach ($courses as $course)
                    <option value="{{ $course->course_id }}" @selected((string) old('course_id') === (string) $course->course_id)>{{ $course->course_desc }} ({{ $course->course_name }})</option>
                @endforeach
            </select>
            <x-ui.forms.field-error field="course_id" />
        </div>
        @foreach ($programRequest->majors as $requestedMajor)
            <div>
                <label for="program-major-mapping-{{ $requestedMajor->id }}" class="field-label">CAIS major for {{ $requestedMajor->name }} (required for approval)</label>
                <select id="program-major-mapping-{{ $requestedMajor->id }}" name="major_mappings[{{ $requestedMajor->id }}]" class="control">
                    <option value="">Choose the matching CAIS major</option>
                    @foreach ($courses as $course)
                        @foreach ($course->majors as $major)
                            @if (mb_strtolower(trim($major->name)) === mb_strtolower($requestedMajor->name))
                                <option value="{{ $major->major_id }}" @selected((string) old('major_mappings.'.$requestedMajor->id) === (string) $major->major_id)>{{ $major->name }}</option>
                            @endif
                        @endforeach
                    @endforeach
                </select>
                <x-ui.forms.field-error :field="'major_mappings.'.$requestedMajor->id" />
            </div>
        @endforeach
        <div>
            <label for="program-remarks" class="field-label">OLOI remarks</label>
            <textarea id="program-remarks" name="remarks" maxlength="2000" rows="5" class="control text-base" aria-describedby="program-remarks-error">{{ old('remarks') }}</textarea>
            <p id="program-remarks-error" data-approval-remarks-error role="alert" class="mt-2 text-sm text-brand-brown" @if (!$errors->has('remarks')) hidden @endif>{{ $errors->first('remarks') }}</p>
            <p class="mt-2 text-xs text-muted">Required for corrections. Saved remarks are visible to the Chair.</p>
        </div>
        <noscript><label><input type="checkbox" name="confirmed" value="1" required> I confirm the approval or return action selected below.</label></noscript>
        <div class="flex flex-wrap gap-3">
            <button type="submit" name="action" value="approve" class="button-primary">Approve program</button>
            <button type="submit" name="action" value="return" class="button-secondary">Return for corrections</button>
        </div>
    </form>
@endif
