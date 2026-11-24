<h2 id="product">Products</h2>
<ul>
    <li>Title, <strong>goods / service</strong> type (decides PPh 22 or PPh 23), unit, category, picture and default description.</li>
    <li>The price can be typed excl. or incl. tax. <strong>Minimum price</strong> (excl. tax): selling below it needs management approval.</li>
    <li>The SKU is generated and cannot be changed.</li>
    <li>Only <strong>active</strong> products can be chosen on documents. <strong>Activate / Deactivate</strong> on the product list or product page switches a product without opening the edit form. Catalogue products are loaded inactive: filter Status = Inactive, check the price, then activate.</li>
</ul>

<h2 id="variants">Variants</h2>
<p>Size, thickness, colour, …: each variant has its own SKU, price and picture. When a product has active variants, document lines must choose one. A variant used on documents cannot be deleted: set it inactive.</p>

<h2 id="old">Old documents do not change</h2>
<p>Every document line keeps its title, price and tax from when it was created. Changing a product's price never changes existing proposals or invoices.</p>

<?php if (user_can('costs.view')) : ?>
<h2 id="sources">Vendor sources (internal)</h2>
<p>The <strong>Sources</strong> card on the product page: vendor, cost, lead time, quotation date and validity (red = expired), preferred vendor, and the prices on the latest POs. Cost data is never printed on school documents.</p>
<?php endif ?>
