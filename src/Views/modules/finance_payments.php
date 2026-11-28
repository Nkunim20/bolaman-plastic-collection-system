<div class="kpi-grid mb-16">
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
        <div class="kpi-body"><div class="kpi-label">Collectors Paid Total</div><div class="kpi-value"><?= format_money($summary['paid_total'], $currency) ?></div></div>
    </div>
</div>

<section class="card mb-16">
    <div class="card-header">
        <h3>Incoming Payments from Recycling Plants (Recycling Plants → Bolaman)</h3>
        <span class="badge badge-success">Bolaman Revenue</span>
    </div>
    <p class="text-muted mb-12">Automatically billed using approved <strong>Plant Sale Rates</strong> when a recycling plant confirms receipt of a plastic transfer. Finance Staff record incoming settlements here.</p>
    <?php if (empty($summary['plant_invoices'])): ?>
        <div class="empty-state">No recycling plant invoices generated yet. Invoices appear automatically when plants confirm received transfers.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-compact">
                <thead><tr><th>Invoice Ref</th><th>Recycling Plant</th><th>Transfer / Category</th><th>Confirmed Weight × Rate</th><th>Amount Due / Paid</th><th>Status</th><th>Record Incoming Payment</th></tr></thead>
                <tbody>
                <?php foreach ($summary['plant_invoices'] as $inv):
                    $remDue = max(0.0, round((float) $inv['amount_due'] - (float) $inv['amount_paid'], 2));
                ?>
                    <tr>
                        <td><strong><?= e($inv['invoice_reference']) ?></strong><br><small><?= format_date($inv['created_at']) ?></small></td>
                        <td><strong><?= e($inv['plant_name']) ?></strong></td>
                        <td><a href="/transfers/<?= (int) $inv['transfer_id'] ?>/confirmation"><?= e($inv['transfer_reference']) ?></a><br><small><?= e($inv['category_code']) ?></small></td>
                        <td><?= format_weight($inv['billed_weight'], $inv['unit_of_measurement']) ?> × <?= format_money($inv['applied_sale_rate'], $inv['currency']) ?></td>
                        <td>
                            <strong>Due: <?= format_money($inv['amount_due'], $inv['currency']) ?></strong><br>
                            <small class="text-success">Paid: <?= format_money($inv['amount_paid'], $inv['currency']) ?></small>
                        </td>
                        <td><?= status_badge($inv['invoice_status']) ?></td>
                        <td>
                            <?php if ($canRecord && $remDue > 0.009 && !in_array($inv['invoice_status'], ['paid','cancelled'], true)): ?>
                                <form method="post" action="/finance/plant-invoices/<?= (int) $inv['invoice_id'] ?>/pay" class="inline-form">
                                    <?= csrf_field() ?>
                                    <?= idempotency_field('plant_pay_' . $inv['invoice_id']) ?>
                                    <input type="number" step="0.01" min="0.01" max="<?= e(number_format($remDue, 2, '.', '')) ?>" name="amount_received" value="<?= e(number_format($remDue, 2, '.', '')) ?>" required style="width:92px">
                                    <select name="payment_method" required>
                                        <?php foreach ((array) $paymentMethods as $pm): ?>
                                            <option value="<?= e($pm) ?>"><?= e($pm) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="transaction_reference" placeholder="Bank / MoMo Ref" style="width:125px">
                                    <button type="submit" class="btn btn-primary btn-sm" data-confirm="Record incoming payment from <?= e($inv['plant_name']) ?>?">Record Received</button>
                                </form>
                            <?php else: ?>
                                <small class="text-muted"><?= e($inv['transaction_reference'] ?: 'Settled') ?></small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($canRecord): ?>
<section class="card mb-16">
    <div class="card-header">
        <h3>Record Collector Payment from Verified Delivery Items</h3>
        <span class="badge badge-info">Double-Payment Protected</span>
    </div>
    <?php if (empty($summary['unpaid_items'])): ?>
        <div class="empty-state">There are no unpaid finalized delivery items awaiting payment.</div>
    <?php else: ?>
        <form method="post" action="/finance/payments" id="financePaymentForm" class="form-stack">
            <?= csrf_field() ?>
            <?= idempotency_field('record_payment') ?>

            <div class="form-grid-3">
                <div class="form-group">
                    <label for="pay_collector_id">Collector *</label>
                    <select id="pay_collector_id" name="collector_id" required>
                        <option value="">— Select Collector —</option>
                        <?php
                        $unpaidCollectorIds = array_unique(array_column($summary['unpaid_items'], 'collector_id'));
                        foreach ($collectors as $c):
                            if (!in_array($c['collector_id'], $unpaidCollectorIds)) continue;
                        ?>
                            <option value="<?= (int) $c['collector_id'] ?>"><?= e($c['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="payment_method">Payment Method *</label>
                    <select id="payment_method" name="payment_method" required>
                        <?php foreach ((array) $paymentMethods as $pm): ?>
                            <option value="<?= e($pm) ?>"><?= e($pm) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="payment_status">Payment Status *</label>
                    <select id="payment_status" name="payment_status">
                        <option value="paid">Paid (Disbursed)</option>
                        <option value="processing">Processing</option>
                        <option value="approved">Approved</option>
                        <option value="pending_review">Pending Review</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="transaction_reference">Transaction Reference (MoMo / Bank Ref)</label>
                    <input type="text" id="transaction_reference" name="transaction_reference" placeholder="e.g. MOMO-20261128-9941">
                </div>
                <div class="form-group">
                    <label for="adjustment_amount">Authorized Adjustment (<?= e($currency) ?>, Optional)</label>
                    <input type="number" step="0.01" id="adjustment_amount" name="adjustment_amount" value="0.00">
                </div>
                <div class="form-group">
                    <label for="adjustment_reason">Adjustment Reason (Required if non-zero)</label>
                    <input type="text" id="adjustment_reason" name="adjustment_reason" placeholder="Triggers maker-checker review">
                </div>
            </div>

            <div class="table-responsive mt-8">
                <table class="table table-compact" id="unpaidItemsTable">
                    <thead><tr><th>Select</th><th>Collector</th><th>Delivery Ref</th><th>Category</th><th>Verified Weight</th><th>Locked Rate</th><th>Remaining Payable</th></tr></thead>
                    <tbody>
                    <?php foreach ($summary['unpaid_items'] as $u): ?>
                        <tr data-collector="<?= (int) $u['collector_id'] ?>">
                            <td><input type="checkbox" name="delivery_item_ids[]" value="<?= (int) $u['delivery_item_id'] ?>" data-amount="<?= (float) $u['remaining_payable'] ?>" class="pay-item-cb"></td>
                            <td><?= e($u['collector_name']) ?></td>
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

            <div class="weighing-totals">
                <div class="btn-group">
                    <button type="button" class="btn btn-outline btn-sm" id="selectAllUnpaidBtn">Select All Visible</button>
                    <span>Selected Subtotal: <strong id="selectedPayTotal"><?= e($currency) ?> 0.00</strong></span>
                </div>
                <button type="submit" class="btn btn-primary" data-confirm="Record this collector payment? The selected delivery items will be locked against duplicate payout.">Record Collector Payment</button>
            </div>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="card mb-16">
    <div class="card-header"><h3>Collector Payment Ledger (<?= count($summary['payments']) ?>)</h3></div>
    <?php if (empty($summary['payments'])): ?>
        <div class="empty-state">No collector payment records found.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Payment Ref</th><th>Collector</th><th>Amount</th><th>Method &amp; Tx Ref</th><th>Status</th><th>Recorded By</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($summary['payments'] as $p): ?>
                    <tr>
                        <td><a href="/payments/<?= (int) $p['payment_id'] ?>"><strong><?= e($p['payment_reference']) ?></strong></a><br><small><?= format_datetime($p['payment_date'] ?: $p['created_at']) ?></small></td>
                        <td><?= e($p['collector_name']) ?> <?= $p['collector_account_status'] !== 'active' ? status_badge($p['collector_account_status']) : '' ?></td>
                        <td>
                            <strong><?= format_money($p['amount'], $p['currency']) ?></strong>
                            <?php if ((float) $p['adjustment_amount'] != 0.0): ?>
                                <br><small class="text-warning">Adj: <?= sprintf('%+.2f', (float) $p['adjustment_amount']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?= e($p['payment_method']) ?><br><small class="text-muted"><?= e($p['transaction_reference'] ?: '—') ?></small></td>
                        <td><?= status_badge($p['payment_status']) ?></td>
                        <td><?= e($p['recorded_by_name']) ?></td>
                        <td>
                            <a href="/payments/<?= (int) $p['payment_id'] ?>" class="link-sm">Details</a>
                            <?php if (!in_array($p['payment_status'], ['paid','cancelled'], true)): ?>
                                <form method="post" action="/finance/payments/<?= (int) $p['payment_id'] ?>/status" class="inline-form mt-4">
                                    <?= csrf_field() ?>
                                    <select name="payment_status">
                                        <option value="approved">Approve</option>
                                        <option value="processing">Processing</option>
                                        <option value="paid">Mark Paid</option>
                                        <option value="disputed">Disputed</option>
                                        <option value="failed">Failed</option>
                                        <option value="cancelled">Cancel</option>
                                    </select>
                                    <button type="submit" class="btn btn-secondary btn-sm">Update</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card mb-16" id="household-incentives">
    <div class="card-header">
        <h3>Household Incentives Approved for Issuance (Operations → Finance)</h3>
        <?php if (!empty($pendingIssueCount)): ?>
            <span class="badge badge-warning"><?= (int) $pendingIssueCount ?> Awaiting Issuance</span>
        <?php else: ?>
            <span class="badge badge-success">All Approved Rewards Issued</span>
        <?php endif; ?>
    </div>
    <p class="text-muted mb-12">Head of Operations / Admin approves qualifying household rewards first. Authorized Finance Staff record the issuance reference and mark each approved reward as <strong>Issued</strong> here.</p>
    <?php if (empty($householdIncentives)): ?>
        <div class="empty-state">No Operations-approved household incentives awaiting issuance yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-compact">
                <thead><tr><th>Household</th><th>Programme &amp; Delivery</th><th>Reward</th><th>Approved By</th><th>Status</th><th>Finance Issuance</th></tr></thead>
                <tbody>
                <?php foreach ($householdIncentives as $hi): ?>
                    <tr>
                        <td><strong><?= e($hi['household_name']) ?></strong><br><small class="text-muted"><?= e($hi['household_phone'] ?: '—') ?></small></td>
                        <td><?= e($hi['programme_name']) ?><br><small class="text-muted"><?= e($hi['delivery_reference'] ?: '—') ?></small></td>
                        <td><strong><?= number_format((float) $hi['amount_or_points'], 2) ?> <?= e($hi['reward_type']) ?></strong></td>
                        <td><?= e($hi['approved_by_name'] ?: 'Operations') ?></td>
                        <td><?= status_badge($hi['incentive_status']) ?></td>
                        <td>
                            <?php if ($canRecord && $hi['incentive_status'] === 'approved'): ?>
                                <form method="post" action="/finance/incentives/<?= (int) $hi['incentive_id'] ?>/issue" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="text" name="issuance_reference" placeholder="Voucher / MoMo Ref (auto if blank)" style="width:170px">
                                    <input type="text" name="issuance_notes" placeholder="Issuance note (optional)" style="width:140px">
                                    <button type="submit" class="btn btn-primary btn-sm" data-confirm="Mark this approved incentive for <?= e($hi['household_name']) ?> as Issued?">Mark Issued</button>
                                </form>
                            <?php elseif ($hi['incentive_status'] === 'issued'): ?>
                                <strong class="text-success"><?= e($hi['issuance_reference'] ?: 'Issued') ?></strong><br>
                                <small class="text-muted">By <?= e($hi['issued_by_name'] ?: 'Finance') ?><?= !empty($hi['issued_at']) ? ' · ' . format_datetime($hi['issued_at']) : '' ?></small>
                            <?php else: ?>
                                <small class="text-muted">Finance Staff only</small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-header"><h3>Payment, Rate &amp; Weight Disputes (<?= count($disputes) ?>)</h3></div>
    <?php if (empty($disputes)): ?>
        <div class="empty-state">No payment or pricing disputes recorded.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-compact">
                <thead><tr><th>Ref</th><th>Raised By</th><th>Type &amp; Target</th><th>Description</th><th>Status</th><th>Resolve</th></tr></thead>
                <tbody>
                <?php foreach ($disputes as $d): ?>
                    <tr>
                        <td><strong><?= e($d['dispute_reference']) ?></strong><br><small><?= format_date($d['created_at']) ?></small></td>
                        <td><?= e($d['raised_by_name']) ?></td>
                        <td><?= e(ucfirst($d['dispute_type'])) ?><br><small><?= e($d['payment_reference'] ?: $d['delivery_reference'] ?: '—') ?></small></td>
                        <td><?= e($d['description']) ?></td>
                        <td><?= status_badge($d['dispute_status']) ?></td>
                        <td>
                            <?php if (in_array($d['dispute_status'], ['open','under_review'], true)): ?>
                                <form method="post" action="/disputes/<?= (int) $d['dispute_id'] ?>/resolve" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="return_to" value="/finance/payments">
                                    <select name="dispute_status">
                                        <option value="under_review">Under Review</option>
                                        <option value="resolved">Resolve</option>
                                        <option value="rejected">Reject</option>
                                    </select>
                                    <input type="text" name="resolution_notes" required placeholder="Resolution notes">
                                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                </form>
                            <?php else: ?>
                                <small><?= e($d['resolution_notes']) ?></small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
