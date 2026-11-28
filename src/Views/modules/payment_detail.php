<section class="card mb-16">
    <div class="card-header">
        <h3>Payment Voucher: <?= e($payment['payment_reference']) ?></h3>
        <?= status_badge($payment['payment_status']) ?>
    </div>
    <dl class="detail-grid">
        <div><dt>Collector</dt><dd><?= e($payment['collector_name']) ?> (<?= e($payment['collector_phone']) ?>)</dd></div>
        <div><dt>Total Payment Amount</dt><dd><strong><?= format_money($payment['amount'], $payment['currency']) ?></strong></dd></div>
        <div><dt>Adjustment</dt><dd><?= format_money($payment['adjustment_amount'], $payment['currency']) ?> <?= $payment['adjustment_reason'] ? '(' . e($payment['adjustment_reason']) . ')' : '' ?></dd></div>
        <div><dt>Payment Method</dt><dd><?= e($payment['payment_method']) ?></dd></div>
        <div><dt>Transaction Reference</dt><dd><?= e($payment['transaction_reference'] ?: '—') ?></dd></div>
        <div><dt>Payment Date</dt><dd><?= format_datetime($payment['payment_date'] ?: $payment['created_at']) ?></dd></div>
        <div><dt>Recorded By (Finance)</dt><dd><?= e($payment['recorded_by_name']) ?></dd></div>
        <div><dt>Approved By</dt><dd><?= e($payment['approved_by_name'] ?: 'Pending') ?></dd></div>
        <div><dt>Payer Policy</dt><dd><?= e($payment['payer_responsibility']) ?></dd></div>
        <div><dt>Notes</dt><dd><?= e($payment['notes'] ?: '—') ?></dd></div>
    </dl>
</section>

<section class="card">
    <div class="card-header"><h3>Supporting Verified Delivery Items &amp; Rate Calculations</h3></div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Delivery Ref</th><th>Hub</th><th>Category</th><th>Verified Weight</th><th>Locked Rate</th><th>Item Value</th><th>Allocated in Payment</th></tr></thead>
            <tbody>
            <?php foreach ($items as $it): ?>
                <tr>
                    <td><a href="/deliveries/<?= (int) $it['delivery_id'] ?>"><?= e($it['delivery_reference']) ?></a></td>
                    <td><?= e($it['point_name']) ?></td>
                    <td><strong><?= e($it['category_code']) ?></strong> — <?= e($it['category_name']) ?></td>
                    <td><?= format_weight($it['verified_weight'], $it['unit_of_measurement']) ?></td>
                    <td><?= format_money($it['applied_rate_per_unit'], $it['currency']) ?> (Rate #<?= (int) $it['rate_id'] ?>)</td>
                    <td><?= format_money($it['calculated_value'], $it['currency']) ?></td>
                    <td><strong><?= format_money($it['amount_allocated'], $it['currency']) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
