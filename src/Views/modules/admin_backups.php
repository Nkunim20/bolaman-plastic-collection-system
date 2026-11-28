<div class="grid-2 mb-16">
    <section class="card">
        <div class="card-header"><h3>Generate New SQL Backup</h3></div>
        <p class="text-muted mb-12">Creates a complete transactional SQL dump of all 32 Bolaman tables and records into <code>database/backups/</code>.</p>
        <form method="post" action="/admin/backups" class="form-stack">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="notes">Backup Notes / Label</label>
                <input type="text" id="notes" name="notes" placeholder="e.g. Pre-monthly close snapshot">
            </div>
            <button type="submit" class="btn btn-primary">Create SQL Backup Now</button>
        </form>
    </section>

    <section class="card">
        <div class="card-header"><h3>Recovery Procedure</h3></div>
        <ol class="mt-8" style="padding-left:18px;line-height:1.7">
            <li>Download the verified `.sql` snapshot from the table below.</li>
            <li>Verify the target database name in `.env` (`DB_NAME`).</li>
            <li>Restore using MySQL CLI: <code>mysql -u root bolaman_plastic_db &lt; bolaman_backup_YYYYMMDD_HHMMSS.sql</code></li>
            <li>Confirm recent records in Audit Logs after restoration.</li>
        </ol>
    </section>
</div>

<section class="card">
    <div class="card-header"><h3>Backup History</h3></div>
    <?php if (empty($backups)): ?>
        <div class="empty-state">No backups generated yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Filename</th><th>Size</th><th>Created By</th><th>Notes</th><th>Timestamp</th><th>Download</th></tr></thead>
                <tbody>
                <?php foreach ($backups as $b): ?>
                    <tr>
                        <td><code><?= e($b['filename']) ?></code></td>
                        <td><?= number_format(((int) $b['file_size_bytes']) / 1024, 1) ?> KB</td>
                        <td><?= e($b['created_by_name']) ?></td>
                        <td><?= e($b['notes']) ?></td>
                        <td><?= format_datetime($b['created_at']) ?></td>
                        <td><a href="/admin/backups/<?= (int) $b['backup_id'] ?>/download" class="btn btn-outline btn-sm">Download SQL</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
