<div class="welcome-banner">
    <div>
        <h2>System Administrator Console</h2>
        <p>Security governance, role permissions, configurable Bolaman policies, immutable audit trails, and SQL backups.</p>
    </div>
    <div class="btn-group">
        <a href="/users" class="btn btn-primary">Manage Accounts &amp; Roles</a>
        <a href="/admin/backups" class="btn btn-outline">Database Backups</a>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Total Accounts</div><div class="kpi-value"><?= array_sum(array_map(static fn($r) => (int) $r['total'], $usersByRole)) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon teal"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Active Accounts</div><div class="kpi-value"><?= array_sum(array_map(static fn($r) => (int) $r['active_count'], $usersByRole)) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Pending Corrections</div><div class="kpi-value"><?= (int) $pendingCorrections ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon sky"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Runtime Health</div><div class="kpi-value text-sm">PHP <?= e($phpVersion) ?><br><small class="text-muted"><?= e($dbVersion) ?></small></div></div>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h3>Users by Role</h3>
            <a href="/users" class="link-sm">Create / Manage →</a>
        </div>
        <table class="table">
            <thead><tr><th>Role</th><th>Total Accounts</th><th>Active</th></tr></thead>
            <tbody>
            <?php foreach ($usersByRole as $r): ?>
                <tr>
                    <td><strong><?= e($r['display_name']) ?></strong> (<code><?= e($r['role_name']) ?></code>)</td>
                    <td><?= (int) $r['total'] ?></td>
                    <td><strong><?= (int) $r['active_count'] ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section class="card">
        <div class="card-header"><h3>Account Status &amp; Admin Shortcuts</h3></div>
        <div class="pill-list mb-12">
            <?php foreach ($statusSummary as $s): ?>
                <span class="collector-chip"><?= status_badge($s['account_status']) ?> <strong><?= (int) $s['total'] ?></strong></span>
            <?php endforeach; ?>
        </div>
        <div class="quick-links-grid">
            <a href="/admin/settings" class="quick-link-box">
                <strong>System Configuration</strong>
                <span>Configure Bolaman business policies, currency &amp; RBAC</span>
            </a>
            <a href="/admin/audit-logs" class="quick-link-box">
                <strong>Audit Trail</strong>
                <span>Inspect immutable before/after logs across all modules</span>
            </a>
            <a href="/ops/disputes" class="quick-link-box">
                <strong>Correction Requests</strong>
                <span>Review audited post-finalization amendment requests</span>
            </a>
            <a href="/admin/backups" class="quick-link-box">
                <strong>Backup &amp; Recovery</strong>
                <span>Generate and download SQL snapshots</span>
            </a>
        </div>
    </section>
</div>

<section class="card mt-16">
    <div class="card-header">
        <h3>Recent System Audit Activity</h3>
        <div class="search-box">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="text" class="table-search-input" data-table="adminAuditTable" placeholder="Filter logs... (press /)">
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-compact" id="adminAuditTable">
            <thead><tr><th>Timestamp</th><th>User</th><th>Role</th><th>Action</th><th>Entity</th><th>Details</th></tr></thead>
            <tbody>
            <?php foreach ($recentLogs as $l): ?>
                <tr>
                    <td><?= format_datetime($l['timestamp']) ?></td>
                    <td><?= e($l['full_name'] ?: 'System') ?></td>
                    <td><?= e($l['role_name'] ?: '—') ?></td>
                    <td><code><?= e($l['action']) ?></code></td>
                    <td><?= e($l['entity_type']) ?> #<?= e($l['entity_id'] ?: '—') ?></td>
                    <td class="truncate-cell"><code><?= e(mb_substr((string) ($l['new_values'] ?: ''), 0, 90)) ?></code></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
