// Reveal validation targets and their containing year/semester disclosures.
// An entry page's step ([data-step]) stays as it is: the stepper alone shows one step at a time, so revealing a field
// on another step must not put two steps on screen.
export function revealDisclosure(element) {
    for (let node = element; node; node = node.parentElement) {
        if (node.hidden && node.dataset?.step === undefined) node.hidden = false;
        if (node.tagName === 'DETAILS') node.open = true;
    }
}
