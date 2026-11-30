/**
 * Record-payment form: live summary of cash + withheld taxes against the open balance, calculated on the server
 * (POST form[data-calc-url] = api/calc/payment/{invoice}; the balance is read from the database).
 */
(() => {
    'use strict';

    const form = document.getElementById('payment-form');

    if (!form) {
        return;
    }

    const calc = App.serverCalc(form.dataset.calcUrl, {
        area: form.querySelector('[data-sum="after"]')?.closest('div.card, div') ?? null,
        collect() {
            const data = new FormData();
            data.append('amount', document.getElementById('amount').value);
            form.querySelectorAll('[data-withheld]').forEach((input) => data.append(input.name, input.value));
            return data;
        },
        render(result) {
            ['cash', 'withheld', 'after'].forEach((key) => {
                form.querySelector(`[data-sum="${key}"]`).textContent = result[key];
            });
            form.querySelector('[data-over]').hidden = !result.over;
        },
        fail() {
            form.querySelectorAll('[data-sum]').forEach((cell) => { cell.textContent = '—'; });
        },
    });

    form.addEventListener('input', (event) => {
        if (event.target.matches('#amount, [data-withheld]')) {
            calc.schedule();
        }
    });
    calc.now();
})();
