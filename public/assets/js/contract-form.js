/**
 * Contract form: school typeahead (new contracts) and the state-money hint (BOS / APBD / APBN or a public school
 * without funding source): no exclusivity, procurement reference required, one fiscal year.
 * Page script: runs again after every htmx navigation and only touches its own elements.
 */
(() => {
    'use strict';

    const form = document.getElementById('contract-form');

    if (!form || form.dataset.ready) {
        return;
    }

    form.dataset.ready = '1';

    const search = document.getElementById('customer_search');
    const customerId = document.getElementById('customer_id');
    const funding = document.getElementById('funding_source_id');
    const exclusive = document.getElementById('exclusive');
    const note = form.querySelector('[data-state-note]');

    const parties = form.querySelectorAll('[name="party_type"]');

    function party() {
        return form.querySelector('[name="party_type"]:checked')?.value
            ?? form.querySelector('input[type="hidden"][name="party_type"]')?.value ?? 'CUSTOMER';
    }

    // Show only the fields of the chosen party (hidden fields are disabled so they are not posted).
    function showParty() {
        const current = party();
        form.querySelectorAll('[data-party]').forEach((box) => {
            const on = box.dataset.party === current;
            box.hidden = !on;
            box.querySelectorAll('input, select, textarea').forEach((el) => {
                if (on) {
                    if (el.dataset.partyOff) {
                        el.disabled = false;
                        delete el.dataset.partyOff;
                    }
                } else if (!el.disabled && el.type !== 'hidden') {
                    el.disabled = true;
                    el.dataset.partyOff = '1';
                }
            });
        });
        refresh();
    }

    function isState() {
        if (party() !== 'CUSTOMER') {
            return false;
        }
        const option = funding?.selectedOptions[0];

        return option && option.value !== '' ? option.dataset.state === '1' : customerId.dataset.schoolStatus === 'PUBLIC';
    }

    function refresh() {
        const state = isState();

        if (note) {
            note.hidden = !state;
        }

        if (exclusive && !exclusive.hasAttribute('data-locked')) {
            exclusive.disabled = state || funding?.disabled === true;

            if (state) {
                exclusive.checked = false;
            }
        }
    }

    if (exclusive?.disabled) {
        exclusive.setAttribute('data-locked', '1');
    }

    if (search && !search.disabled) {
        App.typeahead(search, {
            url: form.dataset.customersUrl,
            label: (c) => c.name,
            detail: (c) => (c.npsn ? `NPSN ${c.npsn}` : ''),
            onSelect: (c) => {
                customerId.value = String(c.id);
                customerId.dataset.schoolStatus = c.school_status || '';
                search.value = c.name;
                refresh();
            },
        });
        search.addEventListener('input', () => {
            customerId.value = '';
        });
    }

    funding?.addEventListener('change', refresh);
    parties.forEach((radio) => radio.addEventListener('change', showParty));
    showParty();
})();
