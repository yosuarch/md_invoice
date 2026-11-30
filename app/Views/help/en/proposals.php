<h2 id="create">Creating a proposal</h2>
<ol>
    <li><strong>Proposals → New proposal</strong>. Choose the school (or <strong>New school</strong>), contact, funding source and sales rep. Empty fields are filled with the school's usual choices (funding source, shipment and payment terms of its last proposal); change them when needed.</li>
    <li>When the school has one active contract, it is preselected under <strong>Part of contract</strong> (choose "Not part of a contract" to unlink). The contract's agreed prices show in the product search. A new order opened from the contract page starts with the agreed products (quantity 1) and is valid at most until the contract ends.</li>
    <li>Add products: title, unit, price and tax are copied from the product. Per line you can change the description, quantity, price, discount and tax, and whether the price you type is <strong>excl.</strong> or <strong>incl. tax</strong>.</li>
    <li>Enter the school's ARKAS / RAB reference, payment terms, delivery and the validity date.</li>
    <li>Same order as last time? <strong>Duplicate</strong> on a proposal opens a new one with the same school, header and lines at <strong>today's prices</strong> (inactive products are left out). Nothing is saved until you save it.</li>
</ol>

<h2 id="status">Status and negotiation</h2>
<ul>
    <li><strong>Draft</strong>: still editable. A draft has no proposal number yet ("Draft #12"); it gets its number when it is <strong>first sent</strong>. A draft that was never sent can be <strong>discarded</strong> by its creator (it goes to the trash).</li>
    <li><strong>Proposed</strong>: sent to the school. Every send is stored as a revision (the PDF shows the revision number). Sending creates a <strong>follow-up call</strong> for the sales rep a few days later and tells management that a proposal waits for approval.</li>
    <li><strong>Under review</strong>: the school asked for changes. Record the request, edit, then <strong>Save &amp; send revision</strong>. The Negotiation card compares the revisions.</li>
    <li><strong>Approved</strong> (by management), or cancelled by the school / the store.</li>
    <li>A few days before a sent proposal expires, its owner gets a <strong>reminder task</strong>: call the school, send a revision with a new validity date, or close it. Nothing is cancelled automatically. Filter the list with <strong>Expiring soon</strong>.</li>
</ul>

<h2 id="minimum">Prices below the minimum</h2>
<p>A line below the product's minimum price is saved but needs management approval ("Minimum" badge). While pending or rejected, the proposal cannot be sent or approved.</p>

<h2 id="spk">PDF, SPK and addendum</h2>
<ul>
    <li>The <strong>Surat Penawaran Harga</strong> is printed with the PDF button.</li>
    <li>Price change after the SPK? <strong>Price change (SPK addendum)</strong> with a reason, only before invoicing. The revision goes back to the school and is approved by management; the addendum is recorded and printable.</li>
</ul>

<h2 id="next">After approval</h2>
<p>The <strong>Next steps</strong> card on the approved proposal shows what is done and what is left:</p>
<ul>
    <li><strong>Work order (SPK)</strong>, optional: <strong>Create SPK</strong> fills it in one click from the proposal, the headmaster and the company profile (edit it afterwards); when a signatory is missing the form opens. Upload the school's own order letter as an attachment.</li>
    <?php if (user_can('invoices.manage')) : ?><li><strong>Invoice</strong>: <strong>Create invoice</strong> copies all lines. Orders of a contract with a payment schedule are invoiced per stage on the contract page.</li><?php endif ?>
    <?php if (user_can('contracts.manage')) : ?><li><strong>Contract</strong>, optional: turn this order into a contract (repeat orders with agreed prices, or a project paid in stages).</li><?php endif ?>
    <?php if (user_can('purchases.manage')) : ?><li>Purchase orders to vendors are drafted from the <strong>delivery note</strong> (vendor split per line).</li><?php endif ?>
    <li><strong>Combined report</strong> once the order is finished (invoiced, paid, delivered).</li>
</ul>
