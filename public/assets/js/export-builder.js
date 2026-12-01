/**
 * Export builder (exports/new): field checkboxes ↔ ordered column list (hidden fields[] inputs), filters added from
 * server-rendered <template>s, live preview from POST exports/preview (the server formats everything), and the
 * builder state copied into the template modal. Page script: runs again after every htmx navigation and only
 * touches its own elements.
 */
(() => {
    'use strict';

    const form = document.getElementById('export-form');

    if (!form || form.dataset.ready === '1') {
        return;
    }

    form.dataset.ready = '1';

    const columns = document.getElementById('export-columns');
    const emptyNote = document.getElementById('export-columns-empty');
    const countBadge = document.getElementById('export-column-count');
    const download = document.getElementById('export-download');
    const filters = document.getElementById('export-filters');
    const addFilter = document.getElementById('export-add-filter');
    const filterTemplates = document.getElementById('export-filter-templates');
    const columnTemplate = document.getElementById('export-column-template');
    const search = document.getElementById('export-field-search');
    const previewArea = document.getElementById('export-preview');
    const rowCount = document.getElementById('export-count');
    const templateState = document.getElementById('export-template-state');
    const tree = form.querySelector('.export-field-tree');

    const checkboxFor = (key) => tree.querySelector(`input[type="checkbox"][value="${CSS.escape(key)}"]`);

    const preview = App.serverCalc(form.dataset.previewUrl, {
        area: previewArea,
        delay: 400,
        collect: () => new FormData(form),
        render(json) {
            if (json.error) {
                previewArea.innerHTML = '';
                const alert = document.createElement('div');
                alert.className = 'alert alert-warning m-3';
                alert.textContent = json.error;
                previewArea.append(alert);
                rowCount.textContent = '';

                return;
            }

            previewArea.innerHTML = json.html;
            rowCount.textContent = App.t('exportRows', Number(json.count).toLocaleString('id-ID'));
        },
        fail() {
            previewArea.innerHTML = '';
            const alert = document.createElement('div');
            alert.className = 'alert alert-danger m-3';
            alert.textContent = App.t('exportPreviewFailed');
            previewArea.append(alert);
        },
    });

    /** Update counters, buttons and the template state, then refresh the preview. */
    function changed() {
        const count = columns.querySelectorAll('[data-column]').length;
        countBadge.textContent = String(count);
        emptyNote.classList.toggle('d-none', count > 0);
        download.disabled = count === 0;
        templateState.value = new URLSearchParams(new FormData(form)).toString();

        if (count === 0) {
            previewArea.innerHTML = '';
            rowCount.textContent = '';

            return;
        }

        preview.schedule();
    }

    /** Append a column for a field checkbox. */
    function addColumn(checkbox) {
        if (columns.querySelector(`[data-column="${CSS.escape(checkbox.value)}"]`)) {
            return;
        }

        const item = columnTemplate.content.firstElementChild.cloneNode(true);
        item.dataset.column = checkbox.value;
        item.querySelector('input[type="hidden"]').value = checkbox.value;
        item.querySelector('[data-column-title]').textContent = checkbox.dataset.header;
        columns.append(item);
    }

    /** Remove the column of a field key. */
    function removeColumn(key) {
        columns.querySelector(`[data-column="${CSS.escape(key)}"]`)?.remove();
        const checkbox = checkboxFor(key);

        if (checkbox) {
            checkbox.checked = false;
        }
    }

    tree.addEventListener('change', (event) => {
        const checkbox = event.target.closest('input[type="checkbox"]');

        if (!checkbox) {
            return;
        }

        event.stopPropagation();

        if (checkbox.checked) {
            addColumn(checkbox);
        } else {
            removeColumn(checkbox.value);
        }

        changed();
    });

    tree.addEventListener('click', (event) => {
        const all = event.target.closest('[data-group-all]');
        const none = event.target.closest('[data-group-none]');

        if (!all && !none) {
            return;
        }

        const group = event.target.closest('[data-group]');
        group.querySelectorAll('[data-field-item]:not(.d-none) input[type="checkbox"]').forEach((checkbox) => {
            checkbox.checked = Boolean(all);

            if (all) {
                addColumn(checkbox);
            } else {
                removeColumn(checkbox.value);
            }
        });
        changed();
    });

    columns.addEventListener('click', (event) => {
        const item = event.target.closest('[data-column]');

        if (!item) {
            return;
        }

        if (event.target.closest('[data-column-up]') && item.previousElementSibling) {
            item.previousElementSibling.before(item);
        } else if (event.target.closest('[data-column-down]') && item.nextElementSibling) {
            item.nextElementSibling.after(item);
        } else if (event.target.closest('[data-column-remove]')) {
            removeColumn(item.dataset.column);
        } else {
            return;
        }

        changed();
    });

    document.getElementById('export-clear').addEventListener('click', () => {
        columns.querySelectorAll('[data-column]').forEach((item) => removeColumn(item.dataset.column));
        changed();
    });

    search.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();

        tree.querySelectorAll('[data-group]').forEach((group) => {
            let visible = 0;

            group.querySelectorAll('[data-field-item]').forEach((item) => {
                const match = q === '' || item.textContent.toLowerCase().includes(q)
                    || (item.querySelector('input')?.dataset.header ?? '').toLowerCase().includes(q);
                item.classList.toggle('d-none', !match);
                visible += match ? 1 : 0;
            });

            group.classList.toggle('d-none', visible === 0);
        });
    });

    addFilter.addEventListener('change', (event) => {
        event.stopPropagation();
        const key = addFilter.value;
        addFilter.value = '';

        const source = filterTemplates.content.querySelector(`[data-filter-key="${CSS.escape(key)}"]`);

        if (!source || filters.querySelector(`[data-filter-key="${CSS.escape(key)}"]`)) {
            return;
        }

        const row = source.cloneNode(true);
        filters.append(row);
        addFilter.querySelector(`option[value="${CSS.escape(key)}"]`).disabled = true;
        row.querySelector('input, select')?.focus();
        changed();
    });

    filters.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-filter-remove]');

        if (!remove) {
            return;
        }

        const row = remove.closest('[data-filter-key]');
        const option = addFilter.querySelector(`option[value="${CSS.escape(row.dataset.filterKey)}"]`);

        if (option) {
            option.disabled = false;
        }

        row.remove();
        changed();
    });

    form.addEventListener('input', (event) => {
        if (event.target !== search) {
            changed();
        }
    });
    form.addEventListener('change', (event) => {
        if (event.target !== search) {
            changed();
        }
    });

    changed();
})();
