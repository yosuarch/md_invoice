<h2 id="create">Creating a delivery note</h2>
<p>From an issued invoice: <strong>Create delivery note</strong>, choose the goods lines and quantities (partial deliveries are fine). The shipping address is copied from the school and can be changed.</p>
<?php if (user_can('purchases.manage')) : ?>
<p><strong>Sources:</strong> each line can be split over our own stock and vendors (<strong>Split</strong>). Every vendor part becomes a draft purchase order for this delivery, direct to the school or to our store. Goods that a vendor delivers to our store must be received on the PO before shipping.</p>
<?php endif ?>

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
<p>When a vendor delivers straight to the school, click <strong>Record vendor receipt from this BAST</strong> once the delivery note is delivered: the receipt of the POs made for this delivery note (and older direct POs of the order) is recorded with the quantities the school received.</p>
<?php endif ?>
