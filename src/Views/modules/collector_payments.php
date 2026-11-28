<div class="grid-2 mb-16">
    <section class="card">
        <div class="card-header"><h3>Unpaid Verified Delivery Items</h3></div>
        <?php if (empty($unpaidItems)): ?>
            <div class="empty-state">All your finalized deliveries have been paid or allocated.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-compact">
                    <thead><tr><th>Delivery</th><th>Category</th><th>Verified Weight</th><th>Rate</th><th>Payable</th></tr></thead>
                    <tbody>
                    <?php foreach ($unpaidItems as $u): ?>
                        <tr>
                            <td><a href="/deliveries/<?= (int) $u['delivery_id'] ?>"><?= e($u['delivery_reference']) ?></a></td>
                            <td><?= e($u['category_code']) ?></td>
                            <td><?= format_weight($u['verified_weight']) ?></td>
                            <td><?= format_money($u['applied_rate_per_unit'], $u['currency']) ?></td>
                            <td><strong><?= format_money($u['remaining_payable'], $u['currency']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h3>Raise a Pricing, Weight or Payment Discrepancy</h3></div>
        <form method="post" action="/collector/disputes" class="form-stack">
            <?= csrf_field() ?>
            <div class="form-row">
                <div class="form-group">
                    <label for="dispute_type">Dispute Type *</label>
                    <select id="dispute_type" name="dispute_type" required>
                        <option value="weight">Verified Weight Discrepancy</option>
                        <option value="pricing">Rate / Pricing Discrepancy</option>
                        <option value="payment">Payment Amount / Reference Issue</option>
                        <option value="rejected_plastic">Rejected Plastic Deduction</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="delivery_id">Related Delivery</label>
                    <select id="delivery_id" name="delivery_id">
                        <option value="">— Select Delivery —</option>
                        <?php foreach ($deliveries as $d): ?>
                            <option value="<?= (int) $d['delivery_id'] ?>"><?= e($d['delivery_reference']) ?> (<?= format_weight($d['total_weight']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label for="payment_id">Related Payment (Optional)</label>
                <select id="payment_id" name="payment_id">
                    <option value="">— Select Payment —</option>
                    <?php foreach ($payments as $p): ?>
                        <option value="<?= (int) $p['payment_id'] ?>"><?= e($p['payment_reference']) ?> (<?= format_money($p['amount'], $p['currency']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="description">Explanation *</label>
                <textarea id="description" name="description" rows="2" required placeholder="Explain the discrepancy clearly..."></textarea>
            </div>
            <button type="submit" class="btn btn-warning btn-sm">Submit Dispute for Review</button>
        </form>
    </section>
</div>

<section class="card mb-16">
    <div class="card-header"><h3>My Payment History</h3></div>
    <?php if (empty($payments)): ?>
        <div class="empty-state">No payment transactions recorded yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Payment Ref</th><th>Amount</th><th>Method</th><th>Transaction Ref</th><th>Status</th><th>Date</th><th>Breakdown</th></tr></thead>
                <tbody>
                <?php foreach ($payments as $p): ?>
                    <tr>
                        <td><strong><?= e($p['payment_reference']) ?></strong></td>
                        <td><strong><?= format_money($p['amount'], $p['currency']) ?></strong></td>
                        <td><?= e($p['payment_method']) ?></td>
                        <td><?= e($p['transaction_reference'] ?: '—') ?></td>
                        <td><?= status_badge($p['payment_status']) ?></td>
                        <td><?= format_datetime($p['payment_date'] ?: $p['created_at']) ?></td>
                        <td><a href="/payments/<?= (int) $p['payment_id'] ?>" class="link-sm">View Items</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card mb-16">
    <div class="card-header"><h3>My Verified Delivery History</h3></div>
    <?php if (empty($deliveries)): ?>
        <div class="empty-state">No deliveries recorded yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Delivery Ref</th><th>Date</th><th>Hub</th><th>Verified By</th><th>Weight</th><th>Calculated Value</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($deliveries as $d): ?>
                    <tr>
                        <td><a href="/deliveries/<?= (int) $d['delivery_id'] ?>"><strong><?= e($d['delivery_reference']) ?></strong></a></td>
                        <td><?= format_datetime($d['delivery_date']) ?></td>
                        <td><?= e($d['point_name']) ?> <?= $d['is_alternative_point'] ? '<span class="badge badge-info">Alt Hub</span>' : '' ?></td>
                        <td><?= e($d['aggregator_name']) ?></td>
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

<?php if (!empty($disputes)): ?>
<section class="card">
    <div class="card-header"><h3>My Submitted Disputes</h3></div>
    <table class="table table-compact">
        <thead><tr><th>Ref</th><th>Type</th><th>Delivery / Payment</th><th>Status</th><th>Resolution Notes</th></tr></thead>
        <tbody>
        <?php foreach ($disputes as $dp): ?>
            <tr>
                <td><?= e($dp['dispute_reference']) ?></td>
                <td><?= e(ucfirst($dp['dispute_type'])) ?></td>
                <td><?= e($dp['delivery_reference'] ?: $dp['payment_reference'] ?: '—') ?></td>
                <td><?= status_badge($dp['dispute_status']) ?></td>
                <td><?= e($dp['resolution_notes'] ?: $dp['description']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>
