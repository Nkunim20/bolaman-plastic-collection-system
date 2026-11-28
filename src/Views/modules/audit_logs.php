<section class="card">
    <div class="card-header">
        <h3>Audit Trail Logs (<?= count($logs) ?>)</h3>
        <form method="get" action="/admin/audit-logs" class="inline-form">
            <input type="text" name="action" value="<?= e($filters['action'] ?? '') ?>" placeholder="Filter action...">
            <input type="text" name="entity_type" value="<?= e($filters['entity_type'] ?? '') ?>" placeholder="Entity type">
            <input type="date" name="date_from" value="<?= e($filters['date_from'] ?? '') ?>">
            <input type="date" name="date_to" value="<?= e($filters['date_to'] ?? '') ?>">
            <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-compact">
            <thead><tr><th>Timestamp</th><th>User</th><th>Action</th><th>Entity</th><th>Old Values</th><th>New Values</th></tr></thead>
            <tbody>
            <?php foreach ($logs as $l): ?>
                <tr>
                    <td><?= format_datetime($l['timestamp']) ?></td>
                    <td><?= e($l['full_name'] ?: 'System') ?><br><small class="text-muted"><?= e($l['role_name'] ?: '') ?></small></td>
                    <td><code><?= e($l['action']) ?></code></td>
                    <td><?= e($l['entity_type']) ?> #<?= e($l['entity_id'] ?: '—') ?></td>
                    <td class="truncate-cell"><code><?= e($l['old_values'] ?: '—') ?></code></td>
                    <td class="truncate-cell"><code><?= e($l['new_values'] ?: '—') ?></code></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
