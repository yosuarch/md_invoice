<h2 id="aging">Receivables aging</h2>
<p>Open invoices per school or per invoice, grouped by age (not yet due up to more than 90 days), with the taxes still to be withheld and the cash still expected.</p>

<h2 id="withholding">Withholding reconciliation</h2>
<p>Compares the expected withholding with what was actually withheld in a period. States: <strong>reconciled</strong>, <strong>proof missing</strong>, <strong>amount differs</strong>, <strong>not withheld</strong>, <strong>unexpected</strong>. Use it to collect bukti potong / NTPN from treasurers.</p>

<h2 id="leadtime">Lead time</h2>
<p>How long each step of an order takes (proposal, approval, invoice, payment, delivery): average, median, fastest and slowest, then one row per order.</p>

<?php if (user_can('costs.view')) : ?>
<h2 id="vendors">Vendor performance</h2>
<p>POs, amount, confirmations, on-time rate, average delay, fill rate and price changes per vendor.</p>
<?php endif ?>

<h2 id="csv">Export</h2>
<p>Every report downloads as CSV that opens directly in Excel with Indonesian settings.</p>
