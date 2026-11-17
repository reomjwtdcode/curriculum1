{{--
    The Department Chair's comment on one semester (Approval\SemesterComments). Shown until final approval; editable
    only while OLOI has returned the curriculum. Expects $items (the semester's subjects), $selectedCurriculum and
    $semesterComments ("{year}-{semester}" => text).
--}}
@php
    $firstSubject = $items->first();
    $yearLevel = (int) ($firstSubject['year_level'] ?? 0);
    $semesterNumber = (int) ($firstSubject['semester'] ?? 0);
    $commentKey = $yearLevel.'-'.$semesterNumber;
    $semesterComment = ($semesterComments ?? [])[$commentKey] ?? null;
    $canComment = $yearLevel > 0 && $semesterNumber > 0 && auth()->user()?->can('comment-on-semesters', [$selectedCurriculum]);
    $thisForm = (int) old('year_level') === $yearLevel && (int) old('semester') === $semesterNumber;
    $fieldId = 'semester-comment-'.$commentKey;
@endphp
@if ($semesterComment !== null || $canComment)
    <div class="semester-comment border-t border-stone-100 px-5 py-4 text-sm">
        @if ($semesterComment !== null)
            <p class="font-semibold text-brand-brown">Department Chair's comment</p>
            <p class="mt-1 whitespace-pre-wrap break-words text-ink">{{ $semesterComment }}</p>
        @endif
        @if ($canComment)
            <details @class(['mt-2' => $semesterComment !== null]) @if ($thisForm && $errors->hasAny(['comment', 'semester'])) open @endif>
                <summary class="cursor-pointer font-semibold text-cobra-green">{{ $semesterComment === null ? 'Add comment' : 'Edit comment' }}</summary>
                <form method="POST" action="{{ route('curricula.semester-comments.update', $selectedCurriculum['id']) }}" class="mt-3 space-y-2">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="year_level" value="{{ $yearLevel }}" />
                    <input type="hidden" name="semester" value="{{ $semesterNumber }}" />
                    <label for="{{ $fieldId }}" class="field-label">Comment on this semester (optional)</label>
                    <p id="{{ $fieldId }}-help" class="text-xs text-muted">For the Contents Noted checklist sent to CHED. It is not printed on the Program of Study or the OAD Checklist. Save an empty comment to remove it.</p>
                    <textarea id="{{ $fieldId }}" name="comment" maxlength="2000" rows="3" class="control w-full" aria-describedby="{{ $fieldId }}-help">{{ $thisForm ? old('comment') : $semesterComment }}</textarea>
                    @if ($thisForm)
                        <x-ui.forms.field-error field="comment" />
                        <x-ui.forms.field-error field="semester" />
                    @endif
                    <button type="submit" class="button-secondary">Save comment</button>
                </form>
            </details>
        @endif
    </div>
@endif
