<section class="card mb-16">
    <div class="card-header">
        <h3>Filter Reports &amp; End-to-End Traceability</h3>
        <a href="/reports?<?= e(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="btn btn-outline btn-sm">Export Traceability CSV</a>
    </div>
    <form method="get" action="/reports" class="form-grid-4">
        <div class="form-group"><label>Date From</label><input type="date" name="date_from" value="<?= e($filters['date_from'] ?? '') ?>"></div>
        <div class="form-group"><label>Date To</label><input type="date" name="date_to" value="<?= e($filters['date_to'] ?? '') ?>"></div>
        <div class="form-group">
            <label>Plastic Category</label>
            <select name="category_id">
                <option value="">All Categories</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int) $c['category_id'] ?>" <?= (string) ($filters['category_id'] ?? '') === (string) $c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Collector</label>
            <select name="collector_id">
                <option value="">All Collectors</option>
                <?php foreach ($collectors as $c): ?>
                    <option value="<?= (int) $c['collector_id'] ?>" <?= (string) ($filters['collector_id'] ?? '') === (string) $c['collector_id'] ? 'selected' : '' ?>><?= e($c['full_name']) ?> (<?= e($c['account_status']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Household</label>
            <select name="household_id">
                <option value="">All Households</option>
                <?php foreach ($households as $h): ?>
                    <option value="<?= (int) $h['household_id'] ?>" <?= (string) ($filters['household_id'] ?? '') === (string) $h['household_id'] ? 'selected' : '' ?>><?= e($h['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Aggregation Point</label>
            <select name="aggregation_point_id">
                <option value="">All Points</option>
                <?php foreach ($points as $pt): ?>
                    <option value="<?= (int) $pt['aggregation_point_id'] ?>" <?= (string) ($filters['aggregation_point_id'] ?? '') === (string) $pt['aggregation_point_id'] ? 'selected' : '' ?>><?= e($pt['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Recycling Plant</label>
            <select name="recycling_plant_id">
                <option value="">All Plants</option>
                <?php foreach ($plants as $pl): ?>
                    <option value="<?= (int) $pl['recycling_plant_id'] ?>" <?= (string) ($filters['recycling_plant_id'] ?? '') === (string) $pl['recycling_plant_id'] ? 'selected' : '' ?>><?= e($pl['plant_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group align-end">
            <button type="submit" class="btn btn-primary btn-sm">Apply Filters</button>
            <a href="/reports" class="btn btn-secondary btn-sm">Reset</a>
        </div>
    </form>
</section>

<div class="kpi-grid mb-16">
    <div class="kpi-card"><div class="kpi-label">Total Verified Plastic</div><div class="kpi-value"><?= format_weight($opsReport['total_verified_kg']) ?></div></div>
    <div class="kpi-card"><div class="kpi-label">Total Verified Value</div><div class="kpi-value"><?= format_money($opsReport['total_payable'], $currency) ?></div></div>
    <?php if ($finReport): ?>
        <div class="kpi-card"><div class="kpi-label">Plant Sales Billed</div><div class="kpi-value"><?= format_money($finReport['plant_billed_total'], $currency) ?></div></div>
        <div class="kpi-card"><div class="kpi-label">Plant Revenue Collected</div><div class="kpi-value"><?= format_money($finReport['plant_received_total'], $currency) ?></div></div>
        <div class="kpi-card"><div class="kpi-label">Collector Payouts Paid</div><div class="kpi-value"><?= format_money($finReport['paid_total'], $currency) ?></div></div>
        <div class="kpi-card"><div class="kpi-label">Outstanding Balances</div><div class="kpi-value text-sm">Plants: <?= format_money($finReport['plant_receivable_total'], $currency) ?><br>Collectors: <?= format_money($finReport['outstanding_total'], $currency) ?></div></div>
    <?php endif; ?>
</div>

<div class="grid-2 mb-16">
    <section class="card">
        <div class="card-header"><h3>Plastic Collected by Category</h3></div>
        <table class="table table-compact">
            <thead><tr><th>Category</th><th>Deliveries</th><th>Verified Weight</th><th>Value</th></tr></thead>
            <tbody>
            <?php foreach ($opsReport['by_category'] as $r): ?>
                <tr><td><strong><?= e($r['category_code']) ?></strong> — <?= e($r['category_name']) ?></td><td><?= (int) $r['deliveries_count'] ?></td><td><?= format_weight($r['total_weight'], $r['unit_of_measurement']) ?></td><td><?= format_money($r['total_value'], $currency) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section class="card">
        <div class="card-header"><h3>Deliveries &amp; Stock by Aggregation Point</h3></div>
        <table class="table table-compact">
            <thead><tr><th>Point</th><th>Deliveries</th><th>Total Received</th><th>Available Stock</th></tr></thead>
            <tbody>
            <?php foreach ($opsReport['by_point'] as $pt): ?>
                <tr><td><strong><?= e($pt['name']) ?></strong></td><td><?= (int) $pt['deliveries_count'] ?></td><td><?= format_weight($pt['total_received_weight']) ?></td><td><?= format_weight($pt['current_stock_weight']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</div>

<div class="grid-2 mb-16">
    <section class="card">
        <div class="card-header"><h3>Collector Performance (Includes Historical Deactivated)</h3></div>
        <table class="table table-compact">
            <thead><tr><th>Collector</th><th>Status</th><th>Deliveries</th><th>Verified Weight</th><th>Value Earned</th></tr></thead>
            <tbody>
            <?php foreach ($opsReport['by_collector'] as $c): ?>
                <tr>
                    <td><?= e($c['collector_name']) ?></td>
                    <td><?= status_badge($c['account_status']) ?></td>
                    <td><?= (int) $c['deliveries_count'] ?></td>
                    <td><?= format_weight($c['total_weight']) ?></td>
                    <td><?= format_money($c['total_earned'], $currency) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section class="card">
        <div class="card-header"><h3>Transfer Discrepancies (<?= count($opsReport['transfer_discrepancies']) ?>)</h3></div>
        <?php if (empty($opsReport['transfer_discrepancies'])): ?>
            <div class="empty-state">No transfer weight discrepancies recorded for the selected filters.</div>
        <?php else: ?>
            <table class="table table-compact">
                <thead><tr><th>Transfer</th><th>Plant</th><th>Dispatched</th><th>Received</th><th>Variance</th><th>Notes</th></tr></thead>
                <tbody>
                <?php foreach ($opsReport['transfer_discrepancies'] as $td): ?>
                    <tr>
                        <td><a href="/transfers/<?= (int) $td['transfer_id'] ?>/confirmation"><?= e($td['transfer_reference']) ?></a></td>
                        <td><?= e($td['plant_name']) ?></td>
                        <td><?= format_weight($td['dispatched_weight']) ?></td>
                        <td><?= format_weight($td['received_weight']) ?></td>
                        <td><strong><?= sprintf('%+.2f kg', (float) $td['discrepancy_weight']) ?></strong></td>
                        <td><?= e($td['discrepancy_notes']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<section class="card">
    <div class="card-header"><h3>End-to-End Plastic Movement Traceability Ledger (<?= count($traceability) ?>)</h3></div>
    <?php if (empty($traceability)): ?>
        <div class="empty-state">No delivery records match the current filters.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-compact">
                <thead>
                    <tr>
                        <th>Household &amp; Request</th>
                        <th>Collector &amp; Delivery</th>
                        <th>Hub &amp; Category</th>
                        <th>Verified Qty &amp; Value</th>
                        <th>Payment Ref</th>
                        <th>Batch &amp; Transfer</th>
                        <th>Recycling Plant Receipt</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($traceability as $tr): ?>
                    <tr>
                        <td><?= e($tr['household_name'] ?: 'Direct / Multi') ?><br><small><?= e($tr['request_reference'] ?: '—') ?></small></td>
                        <td><?= e($tr['collector_name']) ?> <?= $tr['collector_status'] !== 'active' ? status_badge($tr['collector_status']) : '' ?><br><small><a href="/deliveries/<?= (int) $tr['delivery_id'] ?>"><?= e($tr['delivery_reference']) ?></a></small></td>
                        <td><?= e($tr['aggregation_point_name']) ?><br><small><strong><?= e($tr['category_code']) ?></strong></small></td>
                        <td><?= format_weight($tr['verified_weight'], $tr['unit_of_measurement']) ?><br><small><?= format_money($tr['calculated_value'], $tr['currency']) ?></small></td>
                        <td><?= e($tr['payment_references'] ?: 'Unpaid') ?><br><small><?= e($tr['payment_statuses'] ?: '') ?></small></td>
                        <td><?= e($tr['batch_references'] ?: 'Unbatched') ?><br><small><?= e($tr['transfer_references'] ?: 'In Stock') ?></small></td>
                        <td><?= e($tr['recycling_plants'] ?: '—') ?><br><small><?= e($tr['receipt_references'] ?: '') ?> <?= e($tr['receipt_statuses'] ? '(' . $tr['receipt_statuses'] . ')' : '') ?></small></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
