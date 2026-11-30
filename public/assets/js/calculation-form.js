/**
 * Settings → Calculation: the worked examples recalculated on the server with the settings chosen in the form
 * (POST card[data-url] = api/calc/settings, DocumentTotals). Page script: works on its own elements only.
 */
(() => {
    'use strict';

    const form = document.getElementById('calculation-form');
    const card = document.getElementById('calculation-examples');

    if (!form || !card) {
        return;
    }

    const calc = App.serverCalc(card.dataset.url, {
        area: card,
        collect() {
            const data = new FormData();
            ['calc_tax_mode', 'calc_rounding', 'calc_amount_decimals', 'calc_unit_decimals'].forEach((name) => {
                const field = form.querySelector(`[name="${name}"]:checked`) ?? form.querySelector(`[name="${name}"]`);
                data.append(name, field?.value ?? '');
            });
            return data;
        },
        render(result) {
            Object.entries(result.examples ?? {}).forEach(([key, values]) => {
                card.querySelectorAll(`[data-example="${key}"] [data-ex]`).forEach((cell) => {
                    cell.textContent = values[cell.dataset.ex] ?? '';
                });
                const row = card.querySelector(`[data-example="${key}"] [data-ex-row="dpp_total"]`);
                if (row) {
                    row.hidden = values.dpp_total === null;
                }
            });
        },
    });

    form.addEventListener('change', () => calc.now());
})();
