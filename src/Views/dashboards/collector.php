<div class="welcome-banner">
    <div>
        <h2>Collector Workspace — <?= e($currentUser['full_name']) ?></h2>
        <p>
            Area: <strong><?= e($collector['assigned_area'] ?: 'Unassigned') ?></strong> ·
            Default Hub: <strong><?= e($collector['default_point_name'] ?: 'Any authorized hub') ?></strong> ·
            Status: <?= status_badge($collector['availability_status'] ?? 'available') ?>
        </p>
    </div>
    <div class="btn-group">
        <a href="/collector/assignments" class="btn btn-primary">Assignments &amp; Availability</a>
        <a href="/collector/payments" class="btn btn-outline">My Earnings &amp; Payouts</a>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-icon sky"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Active Assignments</div><div class="kpi-value"><?= count($assignedRequests) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v18"/><path d="M5 7h14"/><path d="M4 14l2-7 2 7a2 2 0 0 1-4 0z"/><path d="M16 14l2-7 2 7a2 2 0 0 1-4 0z"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Verified Delivered</div><div class="kpi-value"><?= format_weight($verifiedTotalKg) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Outstanding Payable</div><div class="kpi-value"><?= format_money($outstandingAmount, $currency) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon teal"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Total Paid to Date</div><div class="kpi-value"><?= format_money($paidTotal, $currency) ?></div></div>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h3>Assigned &amp; Upcoming Pickups</h3>
            <a href="/collector/assignments" class="link-sm">Update Progress →</a>
        </div>
        <?php if (empty($assignedRequests)): ?>
            <div class="empty-state">No open collection assignments at the moment.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Ref</th><th>Household &amp; Location</th><th>Schedule</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($assignedRequests as $r): ?>
                        <tr>
                            <td><a href="/requests/<?= (int) $r['request_id'] ?>"><strong><?= e($r['request_reference']) ?></strong></a></td>
                            <td>
                                <strong><?= e($r['household_name']) ?></strong><br>
                                <small class="text-muted"><?= e($r['collection_address']) ?> · <?= e($r['contact_number']) ?></small>
                            </td>
                            <td><?= format_date($r['scheduled_date'] ?: $r['preferred_date']) ?><br><small class="text-muted"><?= e($r['scheduled_time_window'] ?: $r['preferred_time_window']) ?></small></td>
                            <td>
                                <?= status_badge($r['request_status']) ?>
                                <?php if ($r['request_status'] === 'assigned'): ?>
                                    <div class="mt-4"><a href="/collector/assignments" class="btn btn-primary btn-sm">Accept / Decline</a></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h3>Approved Plastic Purchase Rates</h3>
            <a href="/collector/payments" class="link-sm">Disputes (<?= (int) $disputedCount ?>) →</a>
        </div>
        <div class="table-responsive">
            <table class="table table-compact">
                <thead><tr><th>Category</th><th>Approved Rate</th><th>Effective From</th></tr></thead>
                <tbody>
                <?php foreach ($rates as $rt): ?>
                    <tr>
                        <td><strong><?= e($rt['category_code']) ?></strong> — <?= e($rt['category_name']) ?></td>
                        <td><strong><?= format_money($rt['rate_per_unit'], $rt['currency']) ?></strong> / <?= e($rt['unit_of_measurement']) ?></td>
                        <td><?= format_date($rt['effective_from']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<div class="grid-2 mt-16">
    <section class="card">
        <div class="card-header">
            <h3>Recent Aggregation Deliveries</h3>
            <a href="/collector/payments" class="link-sm">Full History →</a>
        </div>
        <?php if (empty($recentDeliveries)): ?>
            <div class="empty-state">No verified aggregation deliveries recorded yet.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Delivery Ref</th><th>Hub</th><th>Verified Weight</th><th>Value</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentDeliveries as $d): ?>
                        <tr>
                            <td><a href="/deliveries/<?= (int) $d['delivery_id'] ?>"><strong><?= e($d['delivery_reference']) ?></strong></a></td>
                            <td><?= e($d['point_name']) ?></td>
                            <td><?= format_weight($d['total_weight']) ?></td>
                            <td><strong><?= format_money($d['total_value'], $currency) ?></strong></td>
                            <td><?= status_badge($d['delivery_status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h3>Recent Alerts</h3>
            <a href="/notifications" class="link-sm">All Alerts →</a>
        </div>
        <?php if (empty($notifications)): ?>
            <div class="empty-state">No notifications yet.</div>
        <?php else: ?>
            <ul class="notif-list">
                <?php foreach (array_slice($notifications, 0, 5) as $n): ?>
                    <li class="<?= $n['is_read'] ? '' : 'unread' ?>">
                        <strong><?= e($n['title']) ?></strong>
                        <p><?= e($n['message']) ?></p>
                        <small><?= format_datetime($n['created_at']) ?></small>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
