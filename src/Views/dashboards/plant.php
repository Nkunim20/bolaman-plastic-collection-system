<div class="welcome-banner">
    <div>
        <h2><?= e($plant['plant_name'] ?? 'Recycling Plant') ?></h2>
        <p><?= e($plant['address'] ?? '') ?> · <?= e($plant['contact_information'] ?? '') ?></p>
    </div>
    <a href="/plant/transfers" class="btn btn-primary">Confirm Incoming Transfers</a>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-icon amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Pending Confirmations</div><div class="kpi-value"><?= count($pendingConfirm) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon sky"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Total Transfers Addressed</div><div class="kpi-value"><?= count($transfers) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Total Plastic Confirmed</div><div class="kpi-value"><?= format_weight($totalReceivedKg) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon rose"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Quantity Discrepancies</div><div class="kpi-value"><?= count($discrepancies) ?></div></div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h3>Incoming Transfers Awaiting Confirmation</h3>
        <a href="/plant/transfers" class="link-sm">Open Transfer Console →</a>
    </div>
    <?php if (empty($pendingConfirm)): ?>
        <div class="empty-state">All dispatched plastic batches have been confirmed.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Transfer Ref</th><th>Batch</th><th>Category</th><th>From Hub</th><th>Dispatched Qty</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($pendingConfirm as $t): ?>
                    <tr>
                        <td><strong><?= e($t['transfer_reference']) ?></strong></td>
                        <td><?= e($t['batch_reference']) ?></td>
                        <td><?= e($t['category_name']) ?></td>
                        <td><?= e($t['point_name']) ?></td>
                        <td><strong><?= format_weight($t['dispatched_weight']) ?></strong></td>
                        <td><a href="/plant/transfers" class="btn btn-primary btn-sm">Confirm Receipt</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card mt-16">
    <div class="card-header">
        <h3>Transfer &amp; Receipt History</h3>
        <div class="search-box">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="text" class="table-search-input" data-table="plantHistTable" placeholder="Search transfers... (press /)">
        </div>
    </div>
    <?php if (empty($transfers)): ?>
        <div class="empty-state">No transfer history recorded for this recycling plant yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table" id="plantHistTable">
                <thead><tr><th>Transfer Ref</th><th>Category</th><th>Dispatched</th><th>Received</th><th>Discrepancy</th><th>Status</th><th>Slip</th></tr></thead>
                <tbody>
                <?php foreach ($transfers as $t): ?>
                    <tr>
                        <td><strong><?= e($t['transfer_reference']) ?></strong></td>
                        <td><?= e($t['category_name']) ?></td>
                        <td><?= format_weight($t['dispatched_weight']) ?></td>
                        <td><?= $t['received_weight'] !== null ? format_weight($t['received_weight']) : 'Pending' ?></td>
                        <td><?= $t['discrepancy_weight'] !== null ? sprintf('%+.2f kg', (float) $t['discrepancy_weight']) : '—' ?></td>
                        <td><?= status_badge($t['transfer_status']) ?></td>
                        <td><a href="/transfers/<?= (int) $t['transfer_id'] ?>/confirmation" class="link-sm">Print Slip</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
