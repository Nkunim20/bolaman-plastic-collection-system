<div class="welcome-banner">
    <div>
        <h2>Aggregator Workspace — <?= e($currentUser['full_name']) ?></h2>
        <p>Assigned Aggregation Points: <strong><?= !empty($assignedPoints) ? e(implode(', ', array_column($assignedPoints, 'name'))) : 'None assigned yet' ?></strong></p>
    </div>
    <div class="btn-group">
        <a href="/aggregation/deliveries" class="btn btn-primary">+ Record &amp; Weigh Delivery</a>
        <a href="/inventory" class="btn btn-outline">Batches &amp; Dispatch</a>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Assigned Points</div><div class="kpi-value"><?= count($assignedPoints) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Expected Pickups</div><div class="kpi-value"><?= count($expectedCollections) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon teal"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Available Stock</div><div class="kpi-value"><?= format_weight(array_sum(array_map(static fn($i) => (float) $i['available_kg'], $inventoryByCat))) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon sky"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Batches Ready</div><div class="kpi-value"><?= count($readyBatches) ?></div></div>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h3>Expected Deliveries (Collected Pickups)</h3>
            <a href="/aggregation/deliveries" class="link-sm">Weigh Incoming →</a>
        </div>
        <?php if (empty($expectedCollections)): ?>
            <div class="empty-state">No collected household pickups awaiting aggregation weighing.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Collection Ref</th><th>Collector</th><th>Household</th><th>Collected At</th></tr></thead>
                    <tbody>
                    <?php foreach ($expectedCollections as $c): ?>
                        <tr>
                            <td><strong><?= e($c['collection_reference']) ?></strong></td>
                            <td><?= e($c['collector_name']) ?></td>
                            <td><?= e($c['household_name']) ?></td>
                            <td><?= format_datetime($c['collection_date']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h3>Current Inventory by Plastic Category</h3>
            <a href="/inventory" class="link-sm">Manage Stock →</a>
        </div>
        <?php if (empty($inventoryByCat)): ?>
            <div class="empty-state">No stock currently stored in batches at your assigned points.</div>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Category</th><th>Available Stock</th><th>Batches</th></tr></thead>
                <tbody>
                <?php foreach ($inventoryByCat as $inv): ?>
                    <tr>
                        <td><strong><?= e($inv['category_code']) ?></strong> — <?= e($inv['category_name']) ?></td>
                        <td><strong><?= format_weight($inv['available_kg']) ?></strong></td>
                        <td><?= (int) $inv['batch_count'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<div class="grid-2 mt-16">
    <section class="card">
        <div class="card-header">
            <h3>Recent Deliveries</h3>
            <a href="/aggregation/deliveries" class="link-sm">All Deliveries →</a>
        </div>
        <?php if (empty($recentDeliveries)): ?>
            <div class="empty-state">No deliveries recorded yet.</div>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Ref</th><th>Collector</th><th>Weight</th><th>Value</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($recentDeliveries as $d): ?>
                    <tr>
                        <td><a href="/deliveries/<?= (int) $d['delivery_id'] ?>"><strong><?= e($d['delivery_reference']) ?></strong></a></td>
                        <td><?= e($d['collector_name']) ?></td>
                        <td><?= format_weight($d['total_weight']) ?></td>
                        <td><strong><?= format_money($d['total_value'], $currency) ?></strong></td>
                        <td><?= status_badge($d['delivery_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h3>Recent Transfers &amp; Plant Confirmations</h3>
            <a href="/inventory" class="link-sm">Dispatch →</a>
        </div>
        <?php if (empty($pendingTransfers)): ?>
            <div class="empty-state">No transfers dispatched yet.</div>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Transfer Ref</th><th>Plant</th><th>Dispatched</th><th>Discrepancy</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($pendingTransfers as $t): ?>
                    <tr>
                        <td><a href="/transfers/<?= (int) $t['transfer_id'] ?>/confirmation"><strong><?= e($t['transfer_reference']) ?></strong></a></td>
                        <td><?= e($t['plant_name']) ?></td>
                        <td><?= format_weight($t['dispatched_weight']) ?></td>
                        <td><?= $t['discrepancy_weight'] !== null ? sprintf('%+.2f kg', (float) $t['discrepancy_weight']) : '—' ?></td>
                        <td><?= status_badge($t['transfer_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>
