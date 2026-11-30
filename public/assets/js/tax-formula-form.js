/**
 * Settings → Lookups → Tax rates: worked example of the tax formula with the rate and DPP factor typed, calculated
 * on the server (POST [data-formula-preview][data-url] = api/calc/tax-formula, DocumentTotals + TaxFormula).
 * The browser only shows the text or the error it gets back. Page script: works on its own elements only.
 */
(() => {
    'use strict';

    const form = document.getElementById('lookup-form');
    const box = form?.querySelector('[data-formula-preview]');

    if (!form || !box) {
        return;
    }

    const calc = App.serverCalc(box.dataset.url, {
        area: box,
        collect() {
            const data = new FormData();
            ['formula', 'rate', 'dpp_numerator', 'dpp_denominator'].forEach((name) => {
                data.append(name, form.querySelector(`[name="${name}"]`)?.value ?? '');
            });
            return data;
        },
        render(result) {
            box.textContent = result.ok ? result.text : result.error;
            box.classList.toggle('text-danger', !result.ok);
            box.classList.toggle('text-body-secondary', result.ok);
        },
        fail() {
            box.textContent = App.t('calcFailed');
            box.classList.add('text-danger');
        },
    });

    form.addEventListener('input', (event) => {
        if (event.target.matches('[name="formula"], [name="rate"], [name="dpp_numerator"], [name="dpp_denominator"]')) {
            calc.schedule();
        }
    });
    calc.now();
})();
