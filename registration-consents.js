(() => {
    'use strict';
    const group = document.getElementById('pv-registration-consents');
    const dialog = document.getElementById('pv-legal-dialog');
    const source = document.getElementById('pv-legal-documents');
    window.PVRegistrationConsents = {
        collect() {
            if (!group) return {};
            return Object.fromEntries(Array.from(group.querySelectorAll('input[data-consent-key]'), input => [
                input.dataset.consentKey, { hash: input.dataset.consentHash, accepted: input.checked }
            ]));
        }
    };
    if (!dialog || !source) return;
    const docs = JSON.parse(source.textContent);
    let opener = null;
    document.addEventListener('click', event => {
        const button = event.target.closest('button[data-pv-document]');
        if (!button || !Object.hasOwn(docs, button.dataset.pvDocument)) return;
        const doc = docs[button.dataset.pvDocument];
        opener = button;
        document.getElementById('pv-legal-title').textContent = doc.title;
        document.getElementById('pv-legal-version').textContent = 'Редакция: ' + doc.version;
        const body = document.getElementById('pv-legal-body');
        body.textContent = doc.text;
        if (!dialog.open) dialog.showModal();
        body.scrollTop = 0;
        document.getElementById('pv-legal-close').focus();
    });
    document.getElementById('pv-legal-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (opener && opener.isConnected) opener.focus({preventScroll:true});
        opener = null;
    });
})();
