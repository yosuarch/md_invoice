<h2 id="start">Start an export</h2>
<p>Open <strong>Export data</strong> and pick a dataset. Each dataset has one row per record: for example <em>Invoices</em> has one row per invoice, <em>Invoice lines</em> one row per line. Choose the dataset with the row you need.</p>

<h2 id="columns">Choose the columns</h2>
<p>Tick fields on the left. Besides the record's own fields you can add fields of linked records (for example the school, the proposal or the invoice of a line). The columns appear on the right in the order of the file; move them with the arrows. Use the search box to find a field quickly.</p>

<h2 id="filters">Filter</h2>
<p>Add filters for a date range, a status, a school, an amount and more. The preview below shows the first rows and how many rows the file will have. You only ever get the records you may see in the app; deleted records are left out.</p>

<h2 id="format">Excel or CSV</h2>
<p><strong>Excel (.xlsx)</strong> keeps amounts as numbers and dates as real dates, so you can sum and sort at once. <strong>CSV</strong> uses semicolons and a decimal comma for Excel with Indonesian settings.</p>
<?php if (user_can('export.raw')) : ?>
<p><strong>Raw values</strong> export the stored codes, lower-case names and ISO dates, with the field keys as column titles: use them to move data to another system.</p>
<?php endif ?>

<h2 id="templates">Templates</h2>
<p>Save a column and filter choice you use often as a <strong>template</strong>. Shared templates appear for every colleague who may export; each of them still sees only the columns and records their own permissions allow. You change or delete only your own templates.</p>

<h2 id="audit">Good to know</h2>
<p>Every download is recorded in the audit log (dataset, columns, filters, rows). One export holds at most 100,000 rows; narrow the date range for more. Cost prices and margins appear only for users who may see costs.</p>
