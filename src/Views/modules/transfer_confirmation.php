<section class="card print-slip">
    <div class="card-header">
        <div>
            <h2>Bolaman Plastic Transfer &amp; Receipt Confirmation</h2>
            <p class="text-muted">Transfer Reference: <strong><?= e($t['transfer_reference']) ?></strong></p>
        </div>
        <button type="button" class="btn btn-outline no-print" onclick="window.print()">Print / Download PDF</button>
    </div>

    <dl class="detail-grid mt-12">
        <div><dt>Origin Aggregation Point</dt><dd><?= e($t['point_name']) ?><br><small><?= e($t['point_address']) ?></small></dd></div>
        <div><dt>Destination Recycling Plant</dt><dd><?= e($t['plant_name']) ?><br><small><?= e($t['plant_address']) ?> | <?= e($t['plant_contact']) ?></small></dd></div>
        <div><dt>Source Batch</dt><dd><?= e($t['batch_reference']) ?></dd></div>
        <div><dt>Plastic Category</dt><dd><strong><?= e($t['category_code']) ?></strong> — <?= e($t['category_name']) ?></dd></div>
        <div><dt>Dispatched By &amp; Date</dt><dd><?= e($t['dispatched_by_name']) ?> on <?= format_datetime($t['dispatch_date']) ?></dd></div>
        <div><dt>Transport Details</dt><dd><?= e($t['transport_details'] ?: '—') ?></dd></div>
        <div><dt>Declared Dispatched Weight</dt><dd><strong><?= format_weight($t['dispatched_weight'], $t['unit_of_measurement']) ?></strong></dd></div>
        <div><dt>Transfer Status</dt><dd><?= status_badge($t['transfer_status']) ?></dd></div>
    </dl>

    <hr class="divider">

    <h3>Recycling Plant Receipt Verification</h3>
    <?php if (!$t['receipt_reference']): ?>
        <div class="empty-state">Pending receipt confirmation by <?= e($t['plant_name']) ?>.</div>
    <?php else: ?>
        <dl class="detail-grid mt-12">
            <div><dt>Receipt Reference</dt><dd><strong><?= e($t['receipt_reference']) ?></strong></dd></div>
            <div><dt>Confirmed By &amp; Date</dt><dd><?= e($t['received_by_name']) ?> on <?= format_datetime($t['received_date']) ?></dd></div>
            <div><dt>Actual Weight Received</dt><dd><strong><?= format_weight($t['received_weight'], $t['unit_of_measurement']) ?></strong></dd></div>
            <div><dt>Variance / Discrepancy</dt><dd><strong><?= sprintf('%+.2f %s', (float) $t['discrepancy_weight'], $t['unit_of_measurement']) ?></strong></dd></div>
            <div><dt>Rejected Weight</dt><dd><?= format_weight($t['rejected_weight'], $t['unit_of_measurement']) ?></dd></div>
            <div><dt>Damaged Weight</dt><dd><?= format_weight($t['damaged_weight'], $t['unit_of_measurement']) ?></dd></div>
            <div class="full-span"><dt>Discrepancy &amp; Inspection Notes</dt><dd><?= e($t['discrepancy_notes'] ?: 'No discrepancies reported.') ?></dd></div>
        </dl>
    <?php endif; ?>
</section>
