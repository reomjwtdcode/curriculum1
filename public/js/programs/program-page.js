import { initializeApprovalActions } from '../approval/approval-actions.js';
import { initializeProgramMajors, majorNames } from './program-majors.js';

export function initializePrograms() {
    initializeApprovalActions();
    const details = document.querySelector('[data-program-details]');
    const submission = document.querySelector('[data-program-request]');
    const submit = submission?.querySelector('button[type="submit"]');
    if (!details) return;
    const saved = JSON.parse(details.dataset.savedProgram);
    const changed = () => details.elements.college.value !== saved.college
        || details.elements.name.value !== saved.name
        || (details.elements.checklist_structure?.value ?? 'separate') !== (saved.checklist_structure ?? 'separate')
        || JSON.stringify(majorNames(details)) !== JSON.stringify(saved.majors);
    const update = () => {
        if (!submit) return;
        submit.disabled = changed();
        submit.textContent = changed() ? 'Save changes before submitting' : 'Submit program to OLOI';
    };
    initializeProgramMajors(details, update);
    details.addEventListener('input', update);
    details.addEventListener('change', update);
    submission?.addEventListener('submit', event => {
        if (!changed()) return;
        event.preventDefault();
        event.stopPropagation();
        update();
    });
    window.addEventListener('pageshow', update);
    update();
}
