<p>Approvals are held by management (the app administrator as a fallback). Everything is recorded in the audit log.</p>

<?php if (user_can('proposals.approve')) : ?>
<h2 id="proposals">Proposals and prices</h2>
<ul>
    <li><strong>Approve</strong> proposed / under-review proposals (also your own; this is logged).</li>
    <li><strong>Prices below the minimum</strong>: the price approval card on the proposal; approve (note optional) or reject (reason required, the creator is notified). Filter "Price approval pending" on the proposal list.</li>
    <li><strong>SPK addendum</strong>: a price revision after the SPK is approved again by you.</li>
</ul>

<h2 id="money">Invoices and payments</h2>
<ul>
    <li><strong>Void</strong> invoices without payments / credit notes, with a reason.</li>
    <li><strong>Reverse payments or refunds</strong> that failed or were entered by mistake, with a reason.</li>
</ul>

<h2 id="contracts">Contracts</h2>
<p>Approve drafts (KTR number), activate without scan when needed, record addenda, complete or terminate contracts.</p>
<?php endif ?>

<h2 id="deletions">Deletion with approval</h2>
<p>Only data not in use (schools, contacts, products, vendors) and drafts without a number can be deleted. A proposal draft that was never sent (no number yet) is simply <strong>discarded</strong> by its creator. Everything else: the app administrator <strong>requests</strong> the deletion with a reason; another user with approval rights <strong>approves or rejects</strong> it (four eyes). Deleted records go to the <strong>Trash</strong> and can be restored.</p>
