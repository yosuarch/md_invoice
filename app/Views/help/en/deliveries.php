<h2 id="create">Creating a delivery note</h2>
<p>From an issued invoice: <strong>Create delivery note</strong>, choose the goods lines and quantities (partial deliveries are fine). The shipping address is copied from the school and can be changed.</p>

<h2 id="status">Status and tracking</h2>
<ul>
    <li><strong>Preparing</strong> → <strong>Shipped</strong> (ship date, courier, tracking number) → <strong>Delivered</strong> (receiver, date).</li>
    <li>Add tracking updates (location, delays) any time while the delivery is open.</li>
    <li>Picked up at the store? Mark it delivered directly.</li>
    <li>Cancel with a reason; delivery notes are never deleted.</li>
</ul>

<h2 id="documents">Documents</h2>
<p>Print the <strong>Surat Jalan</strong> and the <strong>Berita Acara Serah Terima (BAST)</strong> for the school to sign. Upload the signed scans as attachments.</p>

<?php if (user_can('purchases.receive')) : ?>
<h2 id="dropship">Goods delivered directly by a vendor</h2>
<p>When a vendor delivers straight to the school, click <strong>Record vendor receipt from this BAST</strong> once the delivery note is delivered: the PO receipt is recorded with the quantities the school received.</p>
<?php endif ?>
