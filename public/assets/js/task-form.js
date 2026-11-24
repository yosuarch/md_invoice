/**
 * Task form: optional school picker (typeahead over api/customers); the clear button makes it a personal task.
 * Page script: runs again after every htmx navigation and only touches its own elements.
 */
(() => {
    'use strict';

    const form = document.getElementById('task-form');
    const search = document.getElementById('customer_search');
    const customerId = document.getElementById('customer_id');

    if (!form || !search || !customerId || search.dataset.ready) {
        return;
    }

    search.dataset.ready = '1';

    App.typeahead(search, {
        url: form.dataset.customersUrl,
        label: (c) => c.name,
        detail: (c) => (c.npsn ? `NPSN ${c.npsn}` : ''),
        onSelect: (c) => {
            customerId.value = String(c.id);
            search.value = c.name;
        },
    });

    // Typing clears the selection until a school is picked again.
    search.addEventListener('input', () => {
        customerId.value = '';
    });

    document.getElementById('customer_clear')?.addEventListener('click', () => {
        customerId.value = '';
        search.value = '';
        search.focus();
    });
})();
