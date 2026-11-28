<div class="info-banner mb-16">
    <strong>Configurable Incentive Engine:</strong> No reward formula is hardcoded. Until Bolaman activates an approved programme below, households see a clear "Programme Not Yet Active" message and no imaginary rewards are generated. Rewards are evaluated only on verified deliveries — never on registration or unverified requests.
</div>

<section class="card mb-16">
    <div class="card-header"><h3>Configure New Household Incentive Programme</h3></div>
    <form method="post" action="/ops/incentives/programmes" class="form-grid-3">
        <?= csrf_field() ?>
        <div class="form-group">
            <label>Programme Name *</label>
            <input type="text" name="programme_name" required placeholder="e.g. Clean Plastic Loyalty 2026">
        </div>
        <div class="form-group">
            <label>Reward Type / Unit Label *</label>
            <input type="text" name="reward_type_label" required placeholder="e.g. Green Points, Voucher Units, Eco Credits">
        </div>
        <div class="form-group">
            <label>Initial Status</label>
            <select name="programme_status">
                <option value="draft">Draft (Inactive)</option>
                <option value="active">Active (Approved)</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>
        <div class="form-group">
            <label>Calculation Rule Mode</label>
            <select name="calculation_mode">
                <option value="manual">Manual Staff Entry Only</option>
                <option value="per_verified_kg">Multiplier per Verified kg</option>
                <option value="fixed_per_collection">Fixed Reward per Verified Delivery</option>
            </select>
        </div>
        <div class="form-group">
            <label>Configured Reward Rate / Units</label>
            <input type="number" step="0.01" min="0" name="reward_rate" value="0.00">
        </div>
        <div class="form-group">
            <label>Minimum Verified Weight (kg)</label>
            <input type="number" step="0.5" min="0" name="min_verified_kg" value="5.0">
        </div>
        <div class="form-group">
            <label>Start Date</label>
            <input type="date" name="start_date">
        </div>
        <div class="form-group">
            <label>End Date</label>
            <input type="date" name="end_date">
        </div>
        <div class="form-group">
            <label>Eligibility Summary</label>
            <input type="text" name="eligibility_notes" placeholder="e.g. Clean separated recyclable plastics verified at hub">
        </div>
        <div class="form-group full-span">
            <label>Programme Description *</label>
            <textarea name="description" rows="2" required placeholder="Describe how households participate and redeem rewards..."></textarea>
        </div>
        <div class="form-group full-span">
            <button type="submit" class="btn btn-primary btn-sm">Save Incentive Programme</button>
        </div>
    </form>
</section>

<section class="card mb-16">
    <div class="card-header"><h3>Configured Incentive Programmes (<?= count($programmes) ?>)</h3></div>
    <?php if (empty($programmes)): ?>
        <div class="empty-state">No incentive programmes configured yet. Households currently see the "not yet active" notice.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Name</th><th>Reward Unit</th><th>Rules / Config</th><th>Dates</th><th>Status</th><th>Update Status</th></tr></thead>
                <tbody>
                <?php foreach ($programmes as $p): ?>
                    <tr>
                        <td><strong><?= e($p['programme_name']) ?></strong><br><small><?= e($p['description']) ?></small></td>
                        <td><?= e($p['reward_type_label']) ?></td>
                        <td><code><?= e($p['reward_configuration']) ?></code></td>
                        <td><?= format_date($p['start_date']) ?> to <?= format_date($p['end_date']) ?></td>
                        <td><?= status_badge($p['programme_status']) ?></td>
                        <td>
                            <form method="post" action="/ops/incentives/programmes/<?= (int) $p['programme_id'] ?>/status" class="inline-form">
                                <?= csrf_field() ?>
                                <select name="programme_status">
                                    <?php foreach (['inactive','draft','active','paused','ended'] as $st): ?>
                                        <option value="<?= $st ?>" <?= $p['programme_status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-secondary btn-sm">Save</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-header"><h3>Household Incentive Transactions &amp; Approvals</h3></div>
    <?php if (empty($transactions)): ?>
        <div class="empty-state">No household incentive transactions recorded yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-compact">
                <thead><tr><th>Household</th><th>Programme</th><th>Delivery Ref</th><th>Reward</th><th>Status</th><th>Review</th></tr></thead>
                <tbody>
                <?php foreach ($transactions as $t): ?>
                    <tr>
                        <td><?= e($t['household_name']) ?></td>
                        <td><?= e($t['programme_name']) ?></td>
                        <td><?= e($t['delivery_reference'] ?: '—') ?></td>
                        <td><strong><?= number_format((float) $t['amount_or_points'], 2) ?> <?= e($t['reward_type']) ?></strong></td>
                        <td><?= status_badge($t['incentive_status']) ?></td>
                        <td>
                            <?php if ($t['incentive_status'] === 'pending_review'): ?>
                                <form method="post" action="/ops/incentives/transactions/<?= (int) $t['incentive_id'] ?>/review" class="inline-form">
                                    <?= csrf_field() ?>
                                    <select name="decision">
                                        <option value="approved">Approve</option>
                                        <option value="issued">Approve &amp; Issue</option>
                                        <option value="rejected">Reject</option>
                                    </select>
                                    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted text-sm">Reviewed</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
