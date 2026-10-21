// Reveal validation targets and their containing year/semester disclosures.
export function revealDisclosure(element) {
    for (let node = element; node; node = node.parentElement) {
        if (node.hidden) node.hidden = false;
        if (node.tagName === 'DETAILS') node.open = true;
    }
}
