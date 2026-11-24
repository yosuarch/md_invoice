<h2 id="create">Creating a proposal</h2>
<ol>
    <li><strong>Proposals → New proposal</strong>. Choose the school (or <strong>New school</strong>), contact, funding source and sales rep.</li>
    <li>When the school has one active contract, it is preselected under <strong>Part of contract</strong> (choose "Not part of a contract" to unlink). The contract's agreed prices show in the product search.</li>
    <li>Add products: title, unit, price and tax are copied from the product. Per line you can change the description, quantity, price, discount and tax, and whether the price you type is <strong>excl.</strong> or <strong>incl. tax</strong>.</li>
    <li>Enter the school's ARKAS / RAB reference, payment terms, delivery and the validity date.</li>
</ol>

<h2 id="status">Status and negotiation</h2>
<ul>
    <li><strong>Draft</strong>: still editable.</li>
    <li><strong>Proposed</strong>: sent to the school. Every send is stored as a revision (the PDF shows the revision number).</li>
    <li><strong>Under review</strong>: the school asked for changes. Record the request, edit, then <strong>Save &amp; send revision</strong>. The Negotiation card compares the revisions.</li>
    <li><strong>Approved</strong> (by management), or cancelled by the school / the store.</li>
</ul>

<h2 id="minimum">Prices below the minimum</h2>
<p>A line below the product's minimum price is saved but needs management approval ("Minimum" badge). While pending or rejected, the proposal cannot be sent or approved.</p>

<h2 id="spk">PDF, SPK and addendum</h2>
<ul>
    <li>The <strong>Surat Penawaran Harga</strong> is printed with the PDF button.</li>
    <li>Once approved: create the <strong>Surat Perintah Kerja (SPK)</strong> with both signatories. Upload the school's own order letter as an attachment and record its number.</li>
    <li>Price change after the SPK? <strong>Price change (SPK addendum)</strong> with a reason, only before invoicing. The revision goes back to the school and is approved by management; the addendum is recorded and printable.</li>
</ul>

<h2 id="next">After approval</h2>
<ul>
    <?php if (user_can('invoices.manage')) : ?><li><strong>Create invoice</strong>: all lines are copied.</li><?php endif ?>
    <?php if (user_can('purchases.manage')) : ?><li><strong>Order from vendors</strong>: purchase orders for the lines bought from vendors.</li><?php endif ?>
    <?php if (user_can('contracts.manage')) : ?><li><strong>Create contract</strong>: turn this order into a contract (e.g. repeat orders or a project paid in stages).</li><?php endif ?>
    <li><strong>Combined report</strong> once the order is finished (invoiced, paid, delivered).</li>
</ul>
