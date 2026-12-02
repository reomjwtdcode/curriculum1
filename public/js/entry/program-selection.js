export const UNSELECTED_MAJOR = '__choose__';

/**
 * Why the editor is still locked ('' when it is not). `purpose` names what the step is for, such as "extracting the
 * checklist" on Import or "preparing the map"; each lock note on the page gives its own (data-selection-lock).
 */
export function selectionMessage({revision, college, program, major, loading, ready, programs, purpose = 'building the checklist'}) {
    // A revision's program is fixed and authorized by the server.
    if (revision) return '';
    if (!college) return `Select a college and program before ${purpose}.`;
    if (!program) return `Select a program before ${purpose}.`;
    if (!programs.some(choice => choice.id === program && choice.college_id === college)) {
        return `Select a program from this college before ${purpose}.`;
    }
    if (loading) return 'Loading majors and tracks. The checklist will unlock when your selection is complete.';
    if (!ready) return `Majors and tracks could not be loaded. Retry before ${purpose}.`;
    if (major === UNSELECTED_MAJOR) return 'Choose a major / track, or explicitly select No major / track.';
    return '';
}

/**
 * The college for a reopened draft. A chair whose programs are all in one college has it fixed by the page, and it
 * stays even if the draft's program is no longer listed; otherwise the draft program's college ('' when unknown).
 */
export function restoredCollege({fixed, current, program, programs}) {
    if (fixed) return current;
    return programs.find(choice => choice.id === program)?.college_id ?? '';
}
