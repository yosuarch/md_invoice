<h2 id="schools">Schools</h2>
<ul>
    <li>Key data: <strong>NPSN</strong>, school level and <strong>public / private</strong> status. The status decides which taxes the treasurer withholds.</li>
    <li>Addresses use the province → regency / city → district dropdowns; village and street go in the address line. One default billing and one default shipping address.</li>
    <?php if (user_can('customers.manage')) : ?><li>Create and edit schools from the <strong>Schools</strong> menu.</li><?php endif ?>
    <?php if (user_can('proposals.manage')) : ?><li>A new school can also be added straight from the proposal form with <strong>New school</strong>.</li><?php endif ?>
</ul>

<h2 id="contacts">Contact people</h2>
<ul>
    <li>A person is stored once and can be linked to several schools with a role (headmaster, treasurer, operator, committee, …).</li>
    <li>Add a contact on the school page: pick an existing person or enter a new one. Tick WhatsApp for numbers on WhatsApp to get the WhatsApp button.</li>
    <li>One primary contact per school. Someone who left: fill in <strong>left on</strong>; contacts used on proposals are not removed.</li>
    <li>A headmaster with a NIP becomes the school's signatory on SPKs and contracts automatically.</li>
</ul>

<h2 id="reps">Sales reps</h2>
<p>Schools are assigned to sales reps. Sales users only see their own schools and their documents. Choosing a sales rep on a proposal or invoice assigns the school to that rep.</p>
