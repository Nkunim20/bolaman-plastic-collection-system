<section class="card">
    <div class="card-header"><h3>Transfers Addressed to Your Recycling Plant (<?= count($transfers) ?>)</h3></div>
    <p class="text-muted mb-12">Confirm the actual weight received on your plant weighbridge. The aggregation hub's original dispatched weight is preserved untouched; any weight variance, rejection, or damage is recorded as a discrepancy for review.</p>

    <?php if (empty($transfers)): ?>
        <div class="empty-state">No plastic transfers have been dispatched to your recycling plant yet.</div>
    <?php else: ?>
        <?php foreach ($transfers as $t): ?>
            <div class="transfer-card">
                <div class="card-header">
                    <div>
                        <strong><?= e($t['transfer_reference']) ?></strong> — <?= e($t['category_code']) ?> (<?= e($t['category_name']) ?>)
                        <div class="text-muted text-sm">Batch <?= e($t['batch_reference']) ?> | From <?= e($t['point_name']) ?> | Dispatched <?= format_datetime($t['dispatch_date']) ?> | Transport: <?= e($t['transport_details'] ?: 'N/A') ?></div>
                    </div>
                    <div>
                        <?= status_badge($t['transfer_status']) ?>
                        <a href="/transfers/<?= (int) $t['transfer_id'] ?>/confirmation" class="btn btn-outline btn-sm">Confirmation Slip</a>
                    </div>
                </div>

                <div class="transfer-metrics">
                    <span>Declared Dispatched Weight: <strong><?= format_weight($t['dispatched_weight']) ?></strong></span>
                    <?php if ($t['receipt_reference']): ?>
                        <span>Receipt Ref: <strong><?= e($t['receipt_reference']) ?></strong></span>
                        <span>Actual Received: <strong><?= format_weight($t['received_weight']) ?></strong></span>
                        <span>Rejected: <strong><?= format_weight($t['rejected_weight']) ?></strong></span>
                        <span>Damaged: <strong><?= format_weight($t['damaged_weight']) ?></strong></span>
                        <span>Discrepancy: <strong><?= sprintf('%+.2f kg', (float) $t['discrepancy_weight']) ?></strong></span>
                    <?php endif; ?>
                    <?php if (!empty($t['invoice_reference'])): ?>
                        <span>Bolaman Invoice: <strong><?= e($t['invoice_reference']) ?></strong> (<?= format_money($t['amount_due'], $t['invoice_currency'] ?: $currency) ?> — <?= status_badge($t['invoice_status']) ?>)</span>
                    <?php endif; ?>
                </div>

                <?php if ($t['discrepancy_notes']): ?>
                    <p class="mt-8 text-warning"><strong>Discrepancy Notes:</strong> <?= e($t['discrepancy_notes']) ?></p>
                <?php endif; ?>

                <?php if ($t['transfer_status'] === 'dispatched'): ?>
                    <form method="post" action="/plant/transfers/<?= (int) $t['transfer_id'] ?>/confirm" class="form-grid-4 mt-12">
                        <?= csrf_field() ?>
                        <?= idempotency_field('confirm_rcp_' . $t['transfer_id']) ?>
                        <div class="form-group">
                            <label>Actual Received (kg) *</label>
                            <input type="number" step="0.01" min="0" name="received_weight" required value="<?= e($t['dispatched_weight']) ?>">
                        </div>
                        <div class="form-group">
                            <label>Rejected (kg)</label>
                            <input type="number" step="0.01" min="0" name="rejected_weight" value="0.00">
                        </div>
                        <div class="form-group">
                            <label>Damaged (kg)</label>
                            <input type="number" step="0.01" min="0" name="damaged_weight" value="0.00">
                        </div>
                        <div class="form-group">
                            <label>Discrepancy / Inspection Notes</label>
                            <input type="text" name="discrepancy_notes" placeholder="Required if variance or rejects">
                        </div>
                        <div class="form-group full-span">
                            <button type="submit" class="btn btn-primary btn-sm" data-confirm="Confirm receipt of transfer <?= e($t['transfer_reference']) ?>?">Confirm Receipt</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
