// Import step 1 after the PDF has been read: the program and document stay fixed until the user chooses
// "Change program or document", because changing them clears the extracted subjects and every correction.

export const CHANGE_SOURCE_CONFIRMATION = {
    action: 'change-source',
    title: 'Change the program or document?',
    message: 'This clears the extracted subjects, every correction you made to them, and the subjects placed in the curriculum map. You will need to extract the checklist again. Program components and the map\'s legend and headings stay.',
    label: 'Clear and change',
};

/** Which step-1 controls are usable: the fields and Extract before extraction, only "Change" after it. */
export function sourceControls({extracted, busy}) {
    return {fieldsDisabled: busy || extracted, extractHidden: extracted, changeHidden: !extracted};
}
