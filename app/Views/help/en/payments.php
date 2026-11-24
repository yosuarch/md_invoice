<h2 id="record">Recording a payment</h2>
<ol>
    <li>On the invoice: <strong>Record payment</strong>. Enter the date, the cash received, the method and the bank account.</li>
    <li>Add the taxes the treasurer withheld (PPN, PPh) with the <strong>bukti potong / NTPN</strong> number. The proof number can be completed later.</li>
    <li>The invoice status changes automatically: partially paid or paid. Every payment gets a printable <strong>receipt</strong> (KW).</li>
</ol>

<h2 id="overpayment">Overpayment and refunds</h2>
<p>A payment above the open balance must be confirmed; the excess becomes a credit balance. A <strong>refund</strong> pays the credit balance back, at most the cash received. Taxes withheld by the treasurer are not refunded by the store: the treasurer corrects them at the tax office.</p>

<?php if (user_can('payments.reverse')) : ?>
<h2 id="reverse">Reversing a payment</h2>
<p>Bounced transfer or wrong entry? <strong>Reverse</strong> it with a reason. The payment stays visible (struck through); the invoice amounts and status are recalculated. Reverse refunds first when there are any.</p>
<?php endif ?>
