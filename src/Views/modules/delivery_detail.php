<section class="card mb-16">
    <div class="card-header">
        <h3>Delivery Record: <?= e($delivery['delivery_reference']) ?></h3>
        <?= status_badge($delivery['delivery_status']) ?>
    </div>
    <dl class="detail-grid">
        <div><dt>Receiving Aggregation Point</dt><dd><?= e($delivery['point_name']) ?> <?= $delivery['is_alternative_point'] ? '<span class="badge badge-info">Authorized Alternative Point</span>' : '' ?></dd></div>
        <div><dt>Delivering Collector</dt><dd><?= e($delivery['collector_name']) ?></dd></div>
        <div><dt>Receiving Aggregator</dt><dd><?= e($delivery['aggregator_name']) ?></dd></div>
        <div><dt>Household / Collection Source</dt><dd><?= e($delivery['household_name'] ?: 'Direct / Unspecified') ?> <?= $delivery['collection_reference'] ? '(' . e($delivery['collection_reference']) . ')' : '' ?></dd></div>
        <div><dt>Delivery Date</dt><dd><?= format_datetime($delivery['delivery_date']) ?></dd></div>
        <div><dt>Scale Reference</dt><dd><?= e($delivery['scale_reference'] ?: '—') ?></dd></div>
        <div><dt>Expected Weight</dt><dd><?= $delivery['expected_weight'] ? format_weight($delivery['expected_weight']) : '—' ?></dd></div>
        <div><dt>Discrepancy / Rejection Notes</dt><dd><?= e($delivery['discrepancy_notes'] ?: ($delivery['rejection_reason'] ?: 'None')) ?></dd></div>
    </dl>
</section>

<section class="card">
    <div class="card-header"><h3>Classified Plastic Items &amp; Locked Rate Calculations</h3></div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>Category</th><th>Verified Weight</th><th>Rejected</th><th>Locked Approved Rate</th><th>Calculated Value</th><th>Authorized Correction</th></tr>
            </thead>
            <tbody>
            <?php $sumW = 0; $sumV = 0; foreach ($items as $it): $sumW += (float) $it['verified_weight']; $sumV += (float) $it['calculated_value']; ?>
                <tr>
                    <td><strong><?= e($it['category_code']) ?></strong> — <?= e($it['category_name']) ?></td>
                    <td><strong><?= format_weight($it['verified_weight'], $it['unit_of_measurement']) ?></strong></td>
                    <td><?= format_weight($it['rejected_weight'], $it['unit_of_measurement']) ?></td>
                    <td><?= format_money($it['applied_rate_per_unit'], $it['currency']) ?> / <?= e($it['unit_of_measurement']) ?><br><small class="text-muted">Rate #<?= (int) $it['rate_id'] ?> (eff. <?= format_date($it['rate_effective_from']) ?>)</small></td>
                    <td><strong><?= format_money($it['calculated_value'], $it['currency']) ?></strong></td>
                    <td>
                        <?php if (in_array($currentUser['role_name'], ['aggregator','finance','head_of_operations','admin'], true) && $delivery['delivery_status'] === 'finalized'): ?>
                            <form method="post" action="/delivery-items/<?= (int) $it['delivery_item_id'] ?>/request-correction" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="return_to" value="/deliveries/<?= (int) $delivery['delivery_id'] ?>">
                                <input type="number" step="0.01" min="0.01" name="proposed_weight" placeholder="New kg" required style="width:90px">
                                <input type="text" name="reason" placeholder="Audit reason" required>
                                <button type="submit" class="btn btn-warning btn-sm">Request Correction</button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted text-sm">Locked</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th>Total</th>
                    <th><?= format_weight($sumW) ?></th>
                    <th></th>
                    <th></th>
                    <th><?= format_money($sumV, $currency) ?></th>
                    <th></th>
                </tr>
            </tfoot>
        </table>
    </div>
</section>
