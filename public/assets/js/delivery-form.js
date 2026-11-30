/**
 * Delivery note form: courier fields are only relevant for a third-party shipment (THIRD_PARTY);
 * they stay visible but are marked required only then (the server enforces the courier name).
 */
(() => {
    'use strict';

    const select = document.getElementById('shipment_id');

    if (!select) {
        return;
    }

    function update() {
        const thirdParty = select.selectedOptions[0]?.dataset.code === 'THIRD_PARTY';

        document.querySelectorAll('[data-courier]').forEach((el) => el.classList.toggle('opacity-50', !thirdParty));
        document.querySelectorAll('[data-courier-required]').forEach((el) => { el.hidden = !thirdParty; });
        document.getElementById('courier_name').required = thirdParty;
    }

    select.addEventListener('change', update);
    update();
})();

/**
 * Vendor split per line (create form, users with purchases.manage): "+ Split" adds a row from the line's <template>,
 * × removes one (the last row is only cleared), "own stock" hides the delivery select, and the line total is checked
 * against the quantity left to ship by the server. Listeners sit on the form itself (page script, runs again after navigation).
 */
(() => {
    'use strict';

    const form = document.getElementById('delivery-form');

    if (!form) {
        return;
    }

    // Split totals per line against what is left to ship: calculated on the server (api/calc/delivery/{invoice},
    // remaining quantities read from the database). Only on the create form (form[data-calc-url]).
    const calc = form.dataset.calcUrl ? App.serverCalc(form.dataset.calcUrl, {
        collect() {
            const data = new FormData();
            form.querySelectorAll('[data-split-qty]').forEach((input) => data.append(input.name, input.value));
            return data;
        },
        render(result) {
            form.querySelectorAll('[data-splits]').forEach((box) => {
                const line = result.lines?.[box.dataset.line];
                const label = box.querySelector('[data-split-total]');

                if (line && label) {
                    label.textContent = line.label;
                    label.classList.toggle('text-danger', line.over);
                    label.classList.toggle('fw-semibold', line.over);
                }
            });
        },
    }) : null;

    /** Ask the server for the split totals (debounced). */
    function updateTotal() {
        calc?.schedule();
    }

    /** Show the delivery select only for vendor sources. */
    function updateShip(row) {
        const source = row.querySelector('[data-split-source]');
        const ship = row.querySelector('[data-split-ship]');

        if (source && ship) {
            ship.hidden = source.value === 'stock';
        }
    }

    form.addEventListener('click', (event) => {
        const add = event.target.closest('[data-split-add]');
        const remove = event.target.closest('[data-split-remove]');

        if (add) {
            const box = add.closest('[data-splits]');
            const template = box.querySelector('[data-split-template]');
            const rows = box.querySelector('[data-split-rows]');
            const next = Number(box.dataset.next || rows.children.length);
            box.dataset.next = String(next + 1);
            rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__N__', String(next)));
            htmx.process(rows.lastElementChild);
            rows.lastElementChild.querySelector('[data-split-qty]')?.focus();
            updateTotal(box);
        } else if (remove) {
            const box = remove.closest('[data-splits]');
            const row = remove.closest('[data-split-row]');

            if (box.querySelectorAll('[data-split-row]').length > 1) {
                bootstrap.Tooltip.getInstance(row.querySelector('[data-tip]'))?.dispose();
                row.remove();
            } else {
                row.querySelector('[data-split-qty]').value = '';
            }

            updateTotal(box);
        }
    });

    form.addEventListener('input', (event) => {
        if (event.target.matches('[data-split-qty]')) {
            updateTotal(event.target.closest('[data-splits]'));
        }
    });

    form.addEventListener('change', (event) => {
        if (event.target.matches('[data-split-source]')) {
            updateShip(event.target.closest('[data-split-row]'));
        }
    });

    form.querySelectorAll('[data-split-row]').forEach(updateShip);
    calc?.now();
})();
