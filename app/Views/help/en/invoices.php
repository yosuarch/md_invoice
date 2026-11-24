<h2 id="create">Creating an invoice</h2>
<p>From an approved proposal: <strong>Create invoice</strong>. All lines are copied, nothing is retyped. A draft can still change: billing address, shipping cost, bank account, notes. A proposal has at most one valid invoice.</p>

<h2 id="issue">Issuing</h2>
<ul>
    <li><strong>Issue</strong>: the invoice gets its INV number and due date, and is locked.</li>
    <li>The treasurer's expected withholding is calculated from the tax rules (PPN collected, PPh 22, PPh 23, UMKM final tax) from the school's status, funding source and goods / service type. The PDF shows the expected net amount.</li>
    <li>Unpaid invoices past their due date become <strong>Overdue</strong> automatically.</li>
</ul>

<h2 id="correct">Corrections after issue</h2>
<ul>
    <?php if (user_can('credit_notes.manage')) : ?><li><strong>Credit note</strong>: return, price correction or cancellation, per line. Crediting everything makes the invoice <strong>Cancelled</strong>; money already paid goes back with a refund.</li><?php endif ?>
    <li><strong>Void</strong> (management, with a reason): only without payments, withheld taxes or credit notes. The number stays used and the proposal can be invoiced again.</li>
</ul>

<h2 id="stages">Invoices per stage</h2>
<p>For contracts with a payment schedule, invoices are created per stage from the contract page (down payment, progress after a BAST, retention).</p>
