<?php if (user_can('users.manage')) : ?>
<h2 id="users">Users and groups</h2>
<ul>
    <li><strong>app_admin</strong>: the system (users, backups, numbering, calculation, audit log).</li>
    <li><strong>management</strong>: the whole business and all approvals.</li>
    <li><strong>admin</strong>: business administration without approvals.</li>
    <li><strong>sales</strong>, <strong>finance</strong>, <strong>warehouse</strong>: their own work.</li>
</ul>
<p>People who leave are banned, not deleted.</p>
<?php endif ?>

<?php if (user_can('backups.manage')) : ?>
<h2 id="backups">Backups</h2>
<p>Settings → Backups: create, download, delete. <strong>Restore</strong> replaces all data (type RESTORE); a safety backup is made first and everybody is logged out. After a restore the DBA reinstalls the protection triggers. Keep a copy outside the server.</p>
<?php endif ?>

<?php if (user_can('settings.system')) : ?>
<h2 id="numbering">Numbering and calculation</h2>
<p><strong>Document numbering</strong>: the number format per document type with a live example; changing it never renumbers old documents. <strong>Calculation</strong>: tax per line or per total, rounding, whole rupiah, unit price decimals; applies to new documents and drafts.</p>
<?php endif ?>

<?php if (user_can('audit.view')) : ?>
<h2 id="audit">Audit log</h2>
<p>Every change to business data is recorded: who, when, old → new values.</p>
<?php endif ?>

<h2 id="jobs">Daily server jobs</h2>
<p>Scheduled once a day (cron): <code>invoices:mark-overdue</code> (overdue invoices), <code>contracts:check</code> (contract status and reminders) and <code>backup:create --prune</code>. <code>php spark app:check</code> checks that the server is ready.</p>
