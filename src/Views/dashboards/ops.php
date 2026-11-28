<div class="welcome-banner">
    <div>
        <h2>Head of Operations — Command Center</h2>
        <p>Live oversight of household requests, collector assignments, aggregation hubs, approved rates, and recycling transfers.</p>
    </div>
    <div class="btn-group">
        <a href="/ops/requests" class="btn btn-primary">Assign Pending Requests</a>
        <a href="/users" class="btn btn-outline">Create Operational Staff</a>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Registered Households</div><div class="kpi-value"><?= (int) $stats['households'] ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon sky"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Active Collectors</div><div class="kpi-value"><?= (int) $stats['active_collectors'] ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Pending Requests</div><div class="kpi-value"><?= (int) $stats['pending_requests'] ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon teal"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v18"/><path d="M5 7h14"/><path d="M4 14l2-7 2 7a2 2 0 0 1-4 0z"/><path d="M16 14l2-7 2 7a2 2 0 0 1-4 0z"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Verified Plastic</div><div class="kpi-value"><?= format_weight($opsReport['total_verified_kg']) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon sky"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">In Progress</div><div class="kpi-value"><?= (int) $stats['in_progress'] ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Finalized Deliveries</div><div class="kpi-value"><?= (int) $stats['finalized_dels'] ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon rose"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Open Complaints / Disputes</div><div class="kpi-value"><?= (int) ($stats['open_complaints'] + $stats['open_disputes']) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon teal"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Total Verified Payable</div><div class="kpi-value"><?= format_money($opsReport['total_payable'], $currency) ?></div></div>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h3>Pending Collection Requests</h3>
            <a href="/ops/requests" class="link-sm">Assign Collectors →</a>
        </div>
        <?php if (empty($pendingRequests)): ?>
            <div class="empty-state">All collection requests are assigned or completed.</div>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Ref</th><th>Household</th><th>Area</th><th>Preferred Date</th></tr></thead>
                <tbody>
                <?php foreach ($pendingRequests as $r): ?>
                    <tr>
                        <td><a href="/requests/<?= (int) $r['request_id'] ?>"><strong><?= e($r['request_reference']) ?></strong></a></td>
                        <td><?= e($r['household_name']) ?></td>
                        <td><?= e($r['area']) ?></td>
                        <td><?= format_date($r['preferred_date']) ?> (<?= e($r['preferred_time_window']) ?>)</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h3>Collector Availability Roster</h3>
            <a href="/ops/facilities" class="link-sm">Configure Fleet →</a>
        </div>
        <table class="table table-compact">
            <thead><tr><th>Collector</th><th>Area</th><th>Default Hub</th><th>Availability</th></tr></thead>
            <tbody>
            <?php foreach ($collectors as $c): ?>
                <tr>
                    <td><strong><?= e($c['full_name']) ?></strong> <?= $c['account_status'] !== 'active' ? status_badge($c['account_status']) : '' ?></td>
                    <td><?= e($c['assigned_area'] ?: '—') ?></td>
                    <td><?= e($c['default_point_name'] ?: 'Any') ?></td>
                    <td><?= status_badge($c['availability_status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</div>

<div class="grid-2 mt-16">
    <section class="card">
        <div class="card-header">
            <h3>Verified Plastics by Category</h3>
            <a href="/reports" class="link-sm">Full Reports →</a>
        </div>
        <?php if (empty($opsReport['by_category'])): ?>
            <div class="empty-state">No finalized deliveries yet.</div>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Category</th><th>Deliveries</th><th>Verified Weight</th><th>Value</th></tr></thead>
                <tbody>
                <?php foreach ($opsReport['by_category'] as $cat): ?>
                    <tr>
                        <td><strong><?= e($cat['category_code']) ?></strong> — <?= e($cat['category_name']) ?></td>
                        <td><?= (int) $cat['deliveries_count'] ?></td>
                        <td><?= format_weight($cat['total_weight'], $cat['unit_of_measurement']) ?></td>
                        <td><strong><?= format_money($cat['total_value'], $currency) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h3>Aggregation-Point Performance</h3>
            <a href="/inventory" class="link-sm">Inventory &amp; Transfers →</a>
        </div>
        <table class="table">
            <thead><tr><th>Hub</th><th>Deliveries</th><th>Received</th><th>In Stock</th></tr></thead>
            <tbody>
            <?php foreach ($opsReport['by_point'] as $pt): ?>
                <tr>
                    <td><strong><?= e($pt['name']) ?></strong><br><small class="text-muted"><?= e($pt['area']) ?></small></td>
                    <td><?= (int) $pt['deliveries_count'] ?></td>
                    <td><?= format_weight($pt['total_received_weight']) ?></td>
                    <td><strong><?= format_weight($pt['current_stock_weight']) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</div>
