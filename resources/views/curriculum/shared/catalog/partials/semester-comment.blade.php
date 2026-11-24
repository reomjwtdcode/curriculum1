{{--
    The Department Chair's note on one semester (Approval\SemesterComments), printed in its NOTE line on the Program
    of Study for CHED submission. Read-only here: the Chair writes notes in the editor's semester cards while the
    curriculum is a draft or OLOI has returned it. Shown until final approval. Expects $items (the semester's
    subjects) and $semesterComments ("{year}-{semester}" => text).
--}}
@php
    $firstSubject = $items->first();
    $semesterComment = ($semesterComments ?? [])[
        (int) ($firstSubject['year_level'] ?? 0).'-'.(int) ($firstSubject['semester'] ?? 0)
    ] ?? null;
@endphp
@if ($semesterComment !== null)
    <div class="semester-comment border-t border-stone-100 px-5 py-4 text-sm">
        <p class="font-semibold text-brand-brown">Department Chair's note</p>
        <p class="mt-1 whitespace-pre-wrap break-words text-ink">{{ $semesterComment }}</p>
    </div>
@endif
