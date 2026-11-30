/**
 * Contract page: payment schedule editor, product search for the agreed prices (draft: fill the add form;
 * active / expired: add a row to the addendum). Page script: runs again after every htmx navigation and only touches its own elements.
 */
(() => {
    'use strict';

    // Stage plan (draft project contract): add / remove rows, live total of the percentages.
    const plan = document.querySelector('[data-stage-plan]');

    if (plan && !plan.dataset.ready) {
        plan.dataset.ready = '1';
        const body = plan.querySelector('[data-stage-rows]');
        const sumLabel = plan.querySelector('[data-stage-sum]');
        // Total of the percentages from the server (api/calc/stages); the browser does not add them up.
        const calc = App.serverCalc(plan.dataset.calcUrl, {
            collect() {
                const data = new FormData();
                plan.querySelectorAll('[data-stage-percent]').forEach((input) => data.append(input.name, input.value));
                return data;
            },
            render(result) {
                sumLabel.textContent = result.label;
                sumLabel.classList.toggle('text-danger', !result.ok);
                sumLabel.classList.toggle('text-success', result.ok);
            },
        });

        const renumber = () => {
            body.querySelectorAll('[data-stage-row]').forEach((row, i) => {
                row.querySelector('[data-stage-no]').textContent = String(i + 1);
                row.querySelectorAll('[name]').forEach((el) => {
                    el.name = el.name.replace(/stages\[\d+\]/, `stages[${i}]`);
                });
            });
            calc.schedule();
        };

        plan.querySelector('[data-stage-add]').addEventListener('click', () => {
            const last = body.querySelector('[data-stage-row]:last-child');
            const row = last.cloneNode(true);
            row.querySelectorAll('input').forEach((el) => { el.value = ''; });
            row.querySelector('select').value = 'PROGRESS';
            body.appendChild(row);
            renumber();
        });
        body.addEventListener('click', (event) => {
            const remove = event.target.closest('[data-stage-remove]');

            if (remove && body.querySelectorAll('[data-stage-row]').length > 1) {
                remove.closest('[data-stage-row]').remove();
                renumber();
            }
        });
        body.addEventListener('input', renumber);
        renumber();
    }

    const label = (p) => `${p.sku} · ${p.title.toUpperCase()}`;
    const detail = (p) => `${p.price_label} / ${p.unit_code}`; // formatted by the server (api/products)

    // Draft: product search fills the "add agreed price" form.
    const card = document.getElementById('prices');
    const form = card?.querySelector('[data-price-form]');

    if (form && !form.dataset.ready) {
        form.dataset.ready = '1';
        const search = form.querySelector('[data-product-search]');
        App.typeahead(search, {
            url: card.dataset.productsUrl, label, detail,
            onSelect: (p) => {
                form.querySelector('[data-product-id]').value = String(p.id);
                form.querySelector('[data-variant-id]').value = p.variant_id ? String(p.variant_id) : '';
                search.value = label(p);
                form.querySelector('[name="unit_price"]').value = p.unit_price;
            },
        });
    }

    // Addendum modal: add a product row with a new agreed price.
    const addendum = document.querySelector('[data-price-addendum]');
    const addSearch = addendum?.querySelector('[data-addendum-search]');

    if (addSearch && !addSearch.dataset.ready) {
        addSearch.dataset.ready = '1';
        App.typeahead(addSearch, {
            url: addSearch.dataset.productsUrl, label, detail,
            onSelect: (p) => {
                const i = Number(addSearch.dataset.nextIndex);
                addSearch.dataset.nextIndex = String(i + 1);
                const row = document.createElement('tr');
                const title = document.createElement('td');
                title.textContent = p.title.toUpperCase();
                [['product_id', p.id], ['variant_id', p.variant_id ?? '']].forEach(([name, value]) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = `prices[${i}][${name}]`;
                    input.value = String(value);
                    title.appendChild(input);
                });
                const current = document.createElement('td');
                current.className = 'text-end small text-body-secondary';
                current.textContent = '–';
                const cell = document.createElement('td');
                const price = document.createElement('input');
                price.type = 'number';
                price.className = 'form-control form-control-sm text-end';
                price.name = `prices[${i}][unit_price]`;
                price.min = '0';
                price.step = 'any';
                price.value = p.unit_price;
                cell.appendChild(price);
                row.append(title, current, cell);
                addendum.querySelector('[data-price-rows]').appendChild(row);
                addSearch.value = '';
            },
        });
    }
})();
