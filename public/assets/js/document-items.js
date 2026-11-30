/**
 * Editable item table for documents (proposals, draft invoices).
 * Rows are built from <template id="item-row-template"> and posted as items[n][field].
 *
 * No amounts are calculated in the browser: line totals, the price in the other base, the minimum-price warning and
 * the totals come from the server (POST table[data-calc-url] = api/calc/lines, App\Services\CalcPreview with the
 * same DocumentTotals code that stores the amounts). Switching a line between excl. and incl. tax converts the typed
 * price on the server too (table[data-convert-url] = api/calc/convert).
 */
(() => {
    'use strict';

    /**
     * Grow a textarea with its content (line descriptions).
     *
     * @param {HTMLTextAreaElement|null} area
     */
    function autoGrow(area) {
        if (!area) {
            return;
        }
        area.style.height = 'auto';
        area.style.height = area.value === '' ? '' : `${area.scrollHeight + 2}px`;
    }

    /**
     * Set up the item table.
     *
     * @param {HTMLTableElement} table   Table with a first <tbody> for rows, a [data-empty-row] tbody and [data-total] cells;
     *                                   data-calc-url, data-convert-url and optionally data-date (document date). Inputs of the
     *                                   form with data-calc-extra (school, funding source) are posted too, for the
     *                                   estimated treasurer withholding shown in [data-wh] rows.
     * @param {HTMLTemplateElement} template Row template; inputs carry data-name="field".
     * @param {Array<Object>} initialRows Rows to render first.
     * @param {{shippingInput?: HTMLInputElement}} [options] shippingInput: shipping cost added to the total (invoices).
     * @returns {{addRow: function(Object, boolean=): void, recalc: function(): void}}
     */
    function documentItems(table, template, initialRows, options = {}) {
        const body = table.tBodies[0];
        const emptyRow = table.querySelector('[data-empty-row]');
        let counter = 0;
        let ready = false;

        const calc = App.serverCalc(table.dataset.calcUrl, {
            area: table,
            collect() {
                const data = new FormData();
                body.querySelectorAll('[data-item-row] [data-name]').forEach((input) => {
                    data.append(input.name, input.value);
                });
                data.append('shipping_cost', options.shippingInput?.value ?? '');
                data.append('date', table.dataset.date ?? '');
                table.closest('form')?.querySelectorAll('[data-calc-extra]').forEach((input) => {
                    data.append(input.dataset.calcName ?? input.name, input.value);
                });
                return data;
            },
            render: show,
            fail() {
                body.querySelectorAll('[data-line-total]').forEach((cell) => { cell.textContent = '—'; });
                table.querySelectorAll('[data-total]').forEach((cell) => { cell.textContent = '—'; });
                App.toast?.(App.t('calcFailed'), 'danger');
            },
        });

        /**
         * Show the server's answer.
         *
         * @param {{lines: Object<string, Object>, totals: Object<string, string|null>, tax_label: string}} result
         */
        function show(result) {
            body.querySelectorAll('[data-item-row]').forEach((tr) => {
                const line = result.lines?.[tr.dataset.index];

                if (!line) {
                    return;
                }

                const total = tr.querySelector('[data-line-total]');
                total.textContent = line.line_total;
                total.classList.toggle('text-danger', line.negative);
                Object.assign(tr.dataset, { rate: line.tax_rate, dppNum: line.dpp_num ?? '', dppDen: line.dpp_den ?? '', taxFormula: line.tax_formula ?? '' });

                const hint = tr.querySelector('[data-price-hint]');
                if (hint) {
                    hint.textContent = line.hint;
                }

                const warning = tr.querySelector('[data-min-warning]');
                if (warning) {
                    warning.hidden = !line.below_min;
                    warning.textContent = line.below_min ?? '';
                }
            });

            Object.entries(result.totals ?? {}).forEach(([key, value]) => {
                const cell = table.querySelector(`[data-total="${key}"]`);
                if (cell) {
                    cell.textContent = value ?? '';
                }
                const row = table.querySelector(`[data-total-row="${key}"]`);
                if (row) {
                    row.hidden = value === null;
                }
            });

            table.querySelectorAll('[data-tax-label]').forEach((el) => { el.textContent = result.tax_label; });
            showWithholding(result.withholding ?? null);
        }

        /**
         * Estimated treasurer withholding (formatted by the server): one line per tax, total and net amount.
         *
         * @param {{rows: Array<{label: string, amount: string}>, total: string, net: string}|null} wh
         */
        function showWithholding(wh) {
            const visible = wh !== null && wh.rows.length > 0;
            table.querySelectorAll('[data-wh]').forEach((row) => { row.hidden = !visible; });

            if (!visible) {
                return;
            }

            const list = table.querySelector('[data-wh-list]');
            if (list) {
                list.replaceChildren(...wh.rows.map((w) => {
                    const div = document.createElement('div');
                    div.textContent = `${w.label}: ${w.amount}`;
                    return div;
                }));
            }
            table.querySelectorAll('[data-wh-total]').forEach((cell) => { cell.textContent = wh.total; });
            table.querySelectorAll('[data-wh-net]').forEach((cell) => { cell.textContent = wh.net; });
        }

        /**
         * Row numbers and the empty-row placeholder, then a server recalculation.
         *
         * @param {boolean} immediate Recalculate now instead of after typing stops.
         */
        function refresh(immediate = false) {
            const rows = [...body.querySelectorAll('[data-item-row]')];
            rows.forEach((tr, i) => { tr.querySelector('[data-line-no]').textContent = String(i + 1); });
            emptyRow.hidden = rows.length > 0;

            if (!ready) {
                return;
            }

            if (immediate) {
                calc.now();
            } else {
                calc.schedule();
            }
        }

        /**
         * Append a row.
         *
         * @param {Object} data Row values (id, product_id, variant_id, sku, item_title, item_description, unit_code, item_type,
         *                      quantity, unit_price, discount_amount, tax_code, tax_label, tax_rate, dpp_num, dpp_den, tax_formula, price_base).
         * @param {boolean} focus Focus the quantity input.
         */
        function addRow(data, focus = false) {
            const tr = template.content.firstElementChild.cloneNode(true);
            const index = counter++;
            tr.dataset.index = String(index);
            const values = { ...data, orig_tax_code: data.tax_code ?? '' };

            tr.querySelectorAll('[data-name]').forEach((input) => {
                input.name = `items[${index}][${input.dataset.name}]`;
                input.value = values[input.dataset.name] ?? '';
            });

            tr.querySelector('[data-unit]').textContent = data.unit_code ?? '';
            const taxSelect = tr.querySelector('[data-name="tax_code"]');
            if (taxSelect) {
                const code = data.tax_code ?? '';
                if (code !== '' && ![...taxSelect.options].some((o) => o.value === code)) {
                    taxSelect.add(new Option(data.tax_label || code, code)); // copied code no longer offered: keep it
                }
                taxSelect.value = taxSelect.disabled ? '' : code;
            }
            const baseSelect = tr.querySelector('[data-name="price_base"]');
            if (baseSelect) {
                baseSelect.value = data.price_base === 'INCL' ? 'INCL' : 'EXCL';
                tr.dataset.base = baseSelect.value;
            }
            Object.assign(tr.dataset, { rate: data.tax_rate ?? '0', dppNum: data.dpp_num ?? '', dppDen: data.dpp_den ?? '', taxFormula: data.tax_formula ?? '' });
            tr.querySelector('[data-meta]').textContent = [
                data.sku,
                data.item_type === 'SERVICE' ? App.t('service') : App.t('goods'),
            ].filter(Boolean).join(' · ');
            autoGrow(tr.querySelector('[data-name="item_description"]'));

            body.appendChild(tr);
            refresh(true);

            if (focus) {
                const qty = tr.querySelector('[data-name="quantity"]');
                qty.focus();
                qty.select();
            }
        }

        /**
         * Keep the meaning of the typed price when the line switches between excl. and incl. tax (converted on the
         * server with the line's current rate and DPP factor).
         *
         * @param {HTMLTableRowElement} tr
         * @param {string} to 'INCL' or 'EXCL'
         */
        async function convert(tr, to) {
            const price = tr.querySelector('[data-name="unit_price"]');
            const discount = tr.querySelector('[data-name="discount_amount"]');
            const data = new FormData();
            data.append('unit_price', price.value);
            data.append('discount_amount', discount.value);
            data.append('tax_rate', tr.dataset.rate ?? '0');
            data.append('dpp_num', tr.dataset.dppNum ?? '');
            data.append('dpp_den', tr.dataset.dppDen ?? '');
            data.append('tax_formula', tr.dataset.taxFormula ?? '');
            data.append('to', to);

            try {
                const result = await App.postCalc(table.dataset.convertUrl, data);
                price.value = result.unit_price;
                discount.value = result.discount_amount;
            } catch {
                App.toast?.(App.t('calcFailed'), 'danger');
            }
            tr.dataset.base = to;
            refresh(true);
        }

        body.addEventListener('change', (event) => {
            const tr = event.target.closest('[data-item-row]');
            if (!tr) {
                return;
            }
            if (event.target.matches('[data-name="price_base"]') && event.target.value !== tr.dataset.base) {
                convert(tr, event.target.value);
                return;
            }
            refresh(true);
        });

        body.addEventListener('input', (event) => {
            if (event.target.matches('textarea')) {
                autoGrow(event.target);
                return;
            }
            if (event.target.matches('input')) {
                refresh();
            }
        });
        options.shippingInput?.addEventListener('input', () => refresh());
        body.addEventListener('click', (event) => {
            const button = event.target.closest('[data-remove-row]');
            if (button) {
                button.closest('[data-item-row]').remove();
                refresh(true);
            }
        });

        (initialRows ?? []).forEach((row) => addRow(row));
        ready = true;
        refresh(true);

        return { addRow, recalc: () => calc.schedule() };
    }

    /**
     * Product search box that adds a line to the item table (needs typeahead.js).
     * The new line copies SKU, title, description, unit, type, price and tax from the product or its variant
     * (a product with variants is listed once per variant). Prices and tax labels are formatted by the server.
     *
     * @param {HTMLInputElement} input Search input.
     * @param {string|function(): string} url JSON endpoint (api/products).
     * @param {{addRow: function(Object, boolean): void}} items Result of documentItems().
     */
    function productPicker(input, url, items) {
        App.typeahead(input, {
            url,
            label: (p) => `${p.sku} · ${p.title.toUpperCase()}`,
            detail: (p) => `${p.price_label} / ${p.unit_code}`
                + ` · ${p.item_type === 'SERVICE' ? App.t('service') : App.t('goods')}`
                + ` · ${p.tax_code ? p.tax_label : App.t('noTax')}`,
            image: (p) => p.image_url,
            onSelect: (p) => {
                items.addRow({
                    id: '',
                    product_id: p.id,
                    variant_id: p.variant_id ?? '',
                    sku: p.sku,
                    item_title: p.title.toUpperCase(),
                    item_description: p.description ?? '',
                    unit_code: p.unit_code,
                    item_type: p.item_type,
                    quantity: '1',
                    unit_price: p.unit_price,
                    discount_amount: '0',
                    tax_rate: p.tax_rate,
                    tax_code: p.tax_code ?? '',
                    tax_label: p.tax_label ?? '',
                    dpp_num: p.dpp_num ?? '',
                    dpp_den: p.dpp_den ?? '',
                    tax_formula: p.tax_formula ?? '',
                    price_base: p.price_incl_tax ? 'INCL' : 'EXCL',
                }, true);
                input.value = '';
            },
        });
    }

    window.App = Object.assign(window.App ?? {}, { documentItems, productPicker });
})();
