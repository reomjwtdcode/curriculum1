// `subject` labels the name shown in the box: a curriculum by default, or e.g. a user on Manage access (MD/32).
export function confirmAction({action, title, message, curriculum, label, subject = 'Curriculum'}) {
    const dialog = document.getElementById('curriculum-confirmation');
    if (!dialog || typeof dialog.showModal !== 'function') throw new Error('Confirmation dialog is unavailable.');
    if (dialog.open) return Promise.resolve(false);

    dialog.dataset.action = action;
    dialog.querySelector('#confirmation-title').textContent = title;
    dialog.querySelector('#confirmation-message').textContent = message;
    dialog.querySelector('[data-confirm-curriculum]').textContent = curriculum;
    const subjectLabel = dialog.querySelector('[data-confirm-subject]');
    if (subjectLabel) subjectLabel.textContent = subject;
    const accept = dialog.querySelector('[data-confirm-accept]');
    accept.textContent = label;
    accept.disabled = false;
    const previousFocus = document.activeElement;
    const previousOverflow = document.body.style.overflow;

    return new Promise((resolve, reject) => {
        let settled = false;
        function cleanup() {
            dialog.removeEventListener('click', click);
            dialog.removeEventListener('cancel', cancel);
            dialog.removeEventListener('close', cancel);
            document.body.style.overflow = previousOverflow;
        }
        function finish(confirmed) {
            if (settled) return;
            settled = true;
            accept.disabled = true;
            cleanup();
            if (dialog.open) dialog.close();
            if (previousFocus?.isConnected) previousFocus.focus({preventScroll: true});
            resolve(confirmed);
        }
        function cancel(event) {
            event.preventDefault();
            finish(false);
        }
        function click(event) {
            if (event.target.closest('[data-confirm-accept]')) finish(true);
            else if (event.target === dialog || event.target.closest('[data-confirm-cancel]')) finish(false);
        }
        dialog.addEventListener('click', click);
        dialog.addEventListener('cancel', cancel);
        dialog.addEventListener('close', cancel);
        try {
            dialog.showModal();
            document.body.style.overflow = 'hidden';
            dialog.querySelector('[data-confirm-initial]').focus();
        } catch (error) {
            cleanup();
            reject(error);
        }
    });
}

export function cancelConfirmation() {
    const dialog = document.getElementById('curriculum-confirmation');
    if (dialog?.open) dialog.close();
}
