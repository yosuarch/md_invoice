/**
 * Credit note form: live line amounts and totals from the server (POST form[data-calc-url] =
 * api/calc/credit-note/{invoice}, CreditNoteService::preview(): the same checks and DocumentTotals code as saving,
 * with the invoice lines read from the database). The browser calculates nothing.
 * "Credit everything" fills every line with its remaining quantity at the invoice price, the remaining shipping,
 * and selects a cancellation type if none is chosen.
 */
(() => {
    'use strict';

    const form = document.getElementById('credit-note-form');

    if (!form) {
        return;
    }

    const shippingInput = document.getElementById('shipping_amount');

    const calc = App.serverCalc(form.dataset.calcUrl, {
        area: form.querySelector('table'),
        collect() {
            const data = new FormData();
            form.querySelectorAll('[data-credit-line] input:not(:disabled)').forEach((input) => data.append(input.name, input.value));
            data.append('shipping_amount', shippingInput && !shippingInput.disabled ? shippingInput.value : '');
            return data;
        },
        render(result) {
            form.querySelectorAll('[data-credit-line]').forEach((tr) => {
                if (tr.querySelector('[data-field="quantity"]').disabled) {
                    return;
                }
                const cell = tr.querySelector('[data-line-amount]');
                const error = result.errors?.[`lines.${tr.dataset.creditLine}`] ?? null;
                cell.classList.toggle('text-danger', error !== null);
                cell.classList.toggle('small', error !== null);
                cell.textContent = error ?? result.lines?.[tr.dataset.creditLine] ?? '—';
            });

            form.querySelector('[data-shipping-amount]').textContent = result.totals.shipping_cost;
            Object.entries(result.totals).forEach(([key, value]) => {
                const cell = form.querySelector(`[data-total="${key}"]`);
                if (cell) {
                    cell.textContent = value ?? '';
                }
                const row = form.querySelector(`[data-total-row="${key}"]`);
                if (row) {
                    row.hidden = value === null;
                }
            });
            form.querySelector('[data-over]').hidden = !result.over;
        },
        fail() {
            form.querySelectorAll('[data-total]').forEach((cell) => { cell.textContent = '—'; });
            App.toast?.(App.t('calcFailed'), 'danger');
        },
    });

    document.getElementById('credit-all')?.addEventListener('click', () => {
        form.querySelectorAll('[data-credit-line]').forEach((tr) => {
            const qtyInput = tr.querySelector('[data-field="quantity"]');

            if (!qtyInput.disabled) {
                qtyInput.value = tr.dataset.remaining;
                tr.querySelector('[data-field="unit_price"]').value = tr.dataset.price;
            }
        });

        if (shippingInput && !shippingInput.disabled) {
            shippingInput.value = shippingInput.dataset.max;
        }

        const type = document.getElementById('reason_type');

        if (type.value === '' || type.value === 'RETURN' || type.value === 'PRICE_CORRECTION') {
            type.value = 'CANCEL_BY_CLIENT';
        }

        calc.now();
        document.getElementById('reason').focus();
    });

    form.addEventListener('input', (event) => {
        if (event.target.matches('[data-credit-line] input, #shipping_amount')) {
            calc.schedule();
        }
    });
    calc.now();
})();
