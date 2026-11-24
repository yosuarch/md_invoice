<h2 id="own">Your own tasks</h2>
<ol>
    <li>Open <strong>Tasks → New task</strong>.</li>
    <li>Enter the task, the due date and the priority. A school, proposal or invoice is optional.</li>
    <li>Without a school the task is personal: only you (and whoever assigned it) see it.</li>
</ol>
<p>Done? Click <strong>Mark done</strong> and write the outcome. Overdue tasks are shown in red.</p>

<?php if (user_can('tasks.assign')) : ?>
<h2 id="assign">Assigning tasks</h2>
<p>Choose the person in <strong>Assign to</strong>. They are notified; you are notified when the task is done. The "Assigned by me" and "Everyone" filters show the team's tasks; the <strong>Overdue tasks</strong> dashboard card shows what is behind.</p>
<?php endif ?>

<?php if (user_can('crm.view')) : ?>
<h2 id="activities">Activities and follow-ups with schools</h2>
<ul>
    <li>On a school, proposal, invoice or contract page: <strong>Log activity</strong> (call, visit, WhatsApp, email, meeting, note), optionally with the next follow-up.</li>
    <li><strong>Plan follow-up</strong> to remind yourself, e.g. to chase a quotation or a payment.</li>
    <li>The <strong>Activities</strong> menu lists all school activities with open / overdue / today filters.</li>
</ul>
<?php endif ?>

<h2 id="automatic">Automatic tasks</h2>
<p>The app creates high-priority tasks for a contract's owner (its sales rep, else its creator) 30 days before the contract ends and when 80 % and 100 % of its value are used.</p>
