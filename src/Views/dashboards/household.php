<div class="welcome-banner">
    <div>
        <h2>Welcome, <?= e($currentUser['full_name']) ?></h2>
        <p>Collection Address: <strong><?= e($household['address'] ?? 'Not set') ?></strong> · <?= e($household['area'] ?? '') ?></p>
    </div>
    <div class="btn-group">
        <a href="/household/requests" class="btn btn-primary">+ Request Plastic Pickup</a>
        <a href="/guidelines" class="btn btn-outline">Separation Guide</a>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-icon amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
        <div class="kpi-body">
            <div class="kpi-label">Active Requests</div>
            <div class="kpi-value"><?= count($activeRequests) ?></div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v18"/><path d="M5 7h14"/><path d="M4 14l2-7 2 7a2 2 0 0 1-4 0z"/><path d="M16 14l2-7 2 7a2 2 0 0 1-4 0z"/></svg></div>
        <div class="kpi-body">
            <div class="kpi-label">Verified Plastics Recycled</div>
            <div class="kpi-value"><?= format_weight($verifiedTotalKg) ?></div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon sky"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg></div>
        <div class="kpi-body">
            <div class="kpi-label">Available Collectors</div>
            <div class="kpi-value"><?= count($availableCollectors) ?></div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon teal"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></div>
        <div class="kpi-body">
            <div class="kpi-label">Incentive Balance</div>
            <div class="kpi-value">
                <?php if ($activeProgramme): ?>
                    <?= number_format($incentiveBalance, 2) ?> <small class="text-sm"><?= e($activeProgramme['reward_type_label']) ?></small>
                <?php else: ?>
                    <span class="text-muted text-sm">Not Active Yet</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($activeRequests)):
    $latest = $activeRequests[0];
    $stageOrder = ['pending' => 1, 'assigned' => 2, 'accepted' => 2, 'scheduled' => 3, 'on_the_way' => 3, 'collected' => 4, 'delivered' => 5];
    $curStage = $stageOrder[$latest['request_status']] ?? 1;
    $stages = [1 => 'Request Sent', 2 => 'Collector Assigned', 3 => 'Pickup Scheduled', 4 => 'Plastics Collected', 5 => 'Verified at Hub'];
?>
<section class="card mb-16">
    <div class="card-header">
        <h3>Live Tracking: Latest Request <?= e($latest['request_reference']) ?></h3>
        <?= status_badge($latest['request_status']) ?>
    </div>
    <div class="stepper">
        <?php foreach ($stages as $num => $lbl):
            $cls = $num < $curStage ? 'done' : ($num === $curStage ? 'current' : '');
        ?>
            <div class="step-item <?= $cls ?>">
                <span class="step-num"><?= $num < $curStage ? '✓' : $num ?></span>
                <span class="step-label"><?= e($lbl) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h3>Active Collection Requests &amp; Schedule</h3>
            <a href="/household/requests" class="link-sm">Manage All →</a>
        </div>
        <?php if (empty($activeRequests)): ?>
            <div class="empty-state">No active plastic collection requests right now. <br><a href="/household/requests" class="btn btn-primary btn-sm mt-8">Submit Your First Request</a></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Reference</th><th>Schedule</th><th>Assigned Collector</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($activeRequests as $r): ?>
                        <tr>
                            <td><a href="/requests/<?= (int) $r['request_id'] ?>"><strong><?= e($r['request_reference']) ?></strong></a></td>
                            <td>
                                <?= format_date($r['scheduled_date'] ?: $r['preferred_date']) ?><br>
                                <small class="text-muted"><?= e($r['scheduled_time_window'] ?: $r['preferred_time_window']) ?></small>
                            </td>
                            <td>
                                <?php if ($r['collector_name']): ?>
                                    <?= e($r['collector_name']) ?><br><small class="text-muted"><?= e($r['collector_phone']) ?></small>
                                <?php else: ?>
                                    <span class="text-muted">Awaiting assignment</span>
                                <?php endif; ?>
                            </td>
                            <td><?= status_badge($r['request_status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h3>Plastic Separation Guidelines</h3>
            <a href="/guidelines" class="link-sm">Full Guide →</a>
        </div>
        <div class="guide-list">
            <?php foreach ($guidelines as $g): ?>
                <div class="guide-item">
                    <strong><?= e($g['title']) ?></strong>
                    <p><?= e($g['instructions']) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<div class="grid-2 mt-16">
    <section class="card">
        <div class="card-header">
            <h3>Incentive Programme Status</h3>
            <a href="/household/incentives" class="link-sm">Details →</a>
        </div>
        <?php if (!$activeProgramme): ?>
            <div class="info-banner">
                <strong>Incentive Programme Not Yet Active:</strong> Bolaman has not yet activated a household reward scheme. Once an approved programme is published, your verified plastic collections will earn rewards according to its rules.
            </div>
        <?php else: ?>
            <p><strong><?= e($activeProgramme['programme_name']) ?></strong> — <?= e($activeProgramme['description']) ?></p>
            <p class="mt-8">Approved Balance: <strong><?= number_format($incentiveBalance, 2) ?> <?= e($activeProgramme['reward_type_label']) ?></strong></p>
        <?php endif; ?>

        <?php if ($showRates && !empty($rates)): ?>
            <h4 class="mt-16">Published Plastic Reference Rates</h4>
            <table class="table table-compact mt-8">
                <thead><tr><th>Category</th><th>Rate</th></tr></thead>
                <tbody>
                <?php foreach ($rates as $rt): ?>
                    <tr><td><?= e($rt['category_name']) ?></td><td><?= format_money($rt['rate_per_unit'], $rt['currency']) ?> / <?= e($rt['unit_of_measurement']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h3>Available Collectors &amp; Recent Alerts</h3>
            <a href="/notifications" class="link-sm">All Alerts →</a>
        </div>
        <?php if (!empty($availableCollectors)): ?>
            <div class="pill-list mb-12">
                <?php foreach ($availableCollectors as $c): ?>
                    <span class="collector-chip">● <?= e($c['full_name']) ?> · <?= e($c['assigned_area'] ?: 'General') ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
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

<section class="card mt-16">
    <div class="card-header">
        <h3>Collection History &amp; Verified Quantities</h3>
        <div class="search-box">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="text" class="table-search-input" data-table="hhHistoryTable" placeholder="Filter history... (press /)">
        </div>
    </div>
    <?php if (empty($history)): ?>
        <div class="empty-state">No collection history recorded yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table" id="hhHistoryTable">
                <thead><tr><th>Request Ref</th><th>Date</th><th>Pickup Ref</th><th>Delivery Ref</th><th>Verified Plastic</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($history as $h): ?>
                    <tr>
                        <td><a href="/requests/<?= (int) $h['request_id'] ?>"><strong><?= e($h['request_reference']) ?></strong></a></td>
                        <td><?= format_date($h['scheduled_date'] ?: $h['preferred_date']) ?></td>
                        <td><?= e($h['collection_reference'] ?: '—') ?></td>
                        <td><?= e($h['delivery_reference'] ?: '—') ?></td>
                        <td><?= (float) $h['verified_kg'] > 0 ? '<strong>' . format_weight($h['verified_kg']) . '</strong>' : '<span class="text-muted">Pending weighing</span>' ?></td>
                        <td><?= status_badge($h['request_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
