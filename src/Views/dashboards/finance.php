<div class="welcome-banner">
    <div>
        <h2>Finance Dashboard — Collector Payouts</h2>
        <p>Verified-weight payment review, disbursements, and dispute control · Currency: <strong><?= e($currency) ?></strong></p>
    </div>
    <div class="btn-group">
        <a href="/finance/payments" class="btn btn-primary">Process Collector Payments</a>
        <a href="/reports" class="btn btn-outline">Financial Reports</a>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Plant Revenue Received</div><div class="kpi-value"><?= format_money($summary['plant_received_total'], $currency) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon sky"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Owed by Recycling Plants</div><div class="kpi-value"><?= format_money($summary['plant_receivable_total'], $currency) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Owed to Collectors</div><div class="kpi-value"><?= format_money($summary['outstanding_total'], $currency) ?></div></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon teal"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg></div>
        <div class="kpi-body"><div class="kpi-label">Collectors Paid</div><div class="kpi-value"><?= format_money($summary['paid_total'], $currency) ?></div></div>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h3>Verified Unpaid Delivery Items (<?= count($summary['unpaid_items']) ?>)</h3>
            <a href="/finance/payments" class="link-sm">Record Payment →</a>
        </div>
        <?php if (empty($summary['unpaid_items'])): ?>
            <div class="empty-state">All finalized collector deliveries have been paid or allocated.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Delivery</th><th>Collector</th><th>Category</th><th>Weight</th><th>Payable</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($summary['unpaid_items'], 0, 8) as $u): ?>
                        <tr>
                            <td><a href="/deliveries/<?= (int) $u['delivery_id'] ?>"><strong><?= e($u['delivery_reference']) ?></strong></a></td>
                            <td><?= e($u['collector_name']) ?></td>
                            <td><?= e($u['category_code']) ?></td>
                            <td><?= format_weight($u['verified_weight']) ?></td>
                            <td><strong><?= format_money($u['remaining_payable'], $u['currency']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h3>Open Payment / Pricing Disputes</h3>
            <a href="/finance/payments" class="link-sm">Resolve Disputes →</a>
        </div>
        <?php if (empty($openDisputes)): ?>
            <div class="empty-state">No open payment or pricing disputes.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Ref</th><th>Type</th><th>Raised By</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($openDisputes as $d): ?>
                        <tr>
                            <td><strong><?= e($d['dispute_reference']) ?></strong></td>
                            <td><?= e(ucfirst($d['dispute_type'])) ?></td>
                            <td><?= e($d['raised_by_name']) ?></td>
                            <td><?= status_badge($d['dispute_status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card mt-16">
    <div class="card-header">
        <h3>Approved Household Incentives Awaiting Issuance (<?= count($approvedIncentives ?? []) ?>)</h3>
        <a href="/finance/payments#household-incentives" class="link-sm">Issue Rewards →</a>
    </div>
    <?php if (empty($approvedIncentives)): ?>
        <div class="empty-state">No Operations-approved household incentives are currently awaiting Finance issuance.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-compact">
                <thead><tr><th>Household</th><th>Programme</th><th>Delivery Ref</th><th>Reward</th><th>Approved By</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($approvedIncentives, 0, 6) as $hi): ?>
                    <tr>
                        <td><strong><?= e($hi['household_name']) ?></strong></td>
                        <td><?= e($hi['programme_name']) ?></td>
                        <td><?= e($hi['delivery_reference'] ?: '—') ?></td>
                        <td><strong><?= number_format((float) $hi['amount_or_points'], 2) ?> <?= e($hi['reward_type']) ?></strong></td>
                        <td><?= e($hi['approved_by_name'] ?: 'Operations') ?></td>
                        <td><a href="/finance/payments#household-incentives" class="btn btn-primary btn-sm">Issue</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card mt-16">
    <div class="card-header">
        <h3>Recent Collector Payments</h3>
        <a href="/finance/payments" class="link-sm">Full Ledger →</a>
    </div>
    <?php if (empty($summary['payments'])): ?>
        <div class="empty-state">No collector payments recorded yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Payment Ref</th><th>Collector</th><th>Method</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($summary['payments'], 0, 8) as $p): ?>
                    <tr>
                        <td><a href="/payments/<?= (int) $p['payment_id'] ?>"><strong><?= e($p['payment_reference']) ?></strong></a></td>
                        <td><?= e($p['collector_name']) ?> <?= $p['collector_account_status'] !== 'active' ? status_badge($p['collector_account_status']) : '' ?></td>
                        <td><?= e($p['payment_method']) ?></td>
                        <td><strong><?= format_money($p['amount'], $p['currency']) ?></strong></td>
                        <td><?= status_badge($p['payment_status']) ?></td>
                        <td><?= format_datetime($p['payment_date'] ?: $p['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
