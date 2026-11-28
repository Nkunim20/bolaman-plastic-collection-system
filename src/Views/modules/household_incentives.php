<?php if (!$activeProgramme): ?>
    <section class="card">
        <div class="card-header"><h3>Household Plastic Separation Incentive Programme</h3></div>
        <div class="info-banner">
            <strong>Programme Not Yet Active:</strong> Bolaman has not yet activated an official household incentive scheme. No rewards or balances are generated automatically until an approved programme is configured by Bolaman management.
        </div>
        <p class="mt-12 text-muted">Continue separating clean recyclable plastics and submitting collection requests — your verified collection history is preserved on your account.</p>
    </section>
<?php else: ?>
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">Active Programme</div>
            <div class="kpi-value text-sm"><?= e($activeProgramme['programme_name']) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Approved Reward Balance</div>
            <div class="kpi-value"><?= number_format($balance, 2) ?> <small><?= e($activeProgramme['reward_type_label']) ?></small></div>
        </div>
    </div>

    <section class="card mb-16">
        <div class="card-header"><h3>Programme Rules</h3><?= status_badge($activeProgramme['programme_status']) ?></div>
        <p><?= e($activeProgramme['description']) ?></p>
        <?php $elig = json_decode((string) $activeProgramme['eligibility_rules'], true) ?: []; ?>
        <p class="mt-8 text-muted">Eligibility: <?= e($elig['notes'] ?? 'Verified plastic deliveries only.') ?> (Min weight: <?= format_weight($elig['min_verified_kg'] ?? 0) ?>)</p>
    </section>
<?php endif; ?>

<section class="card mt-16">
    <div class="card-header"><h3>My Incentive &amp; Reward History</h3></div>
    <?php if (empty($transactions)): ?>
        <div class="empty-state">No incentive reward transactions recorded yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Date</th><th>Programme</th><th>Delivery / Collection Ref</th><th>Reward</th><th>Status</th><th>Issuance Ref &amp; Notes</th></tr></thead>
                <tbody>
                <?php foreach ($transactions as $t): ?>
                    <tr>
                        <td><?= format_datetime($t['created_at']) ?></td>
                        <td><?= e($t['programme_name']) ?></td>
                        <td><?= e($t['delivery_reference'] ?: ($t['collection_reference'] ?: '—')) ?></td>
                        <td><strong><?= number_format((float) $t['amount_or_points'], 2) ?> <?= e($t['reward_type']) ?></strong></td>
                        <td>
                            <?= status_badge($t['incentive_status']) ?>
                            <?php if ($t['incentive_status'] === 'approved'): ?>
                                <br><small class="text-muted">Awaiting Finance issuance</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($t['issuance_reference'])): ?>
                                <strong class="text-success"><?= e($t['issuance_reference']) ?></strong>
                                <?php if (!empty($t['issued_at'])): ?><br><small class="text-muted">Issued <?= format_date($t['issued_at']) ?></small><?php endif; ?>
                            <?php endif; ?>
                            <?php if (!empty($t['notes'])): ?>
                                <?= !empty($t['issuance_reference']) ? '<br>' : '' ?><small><?= e($t['notes']) ?></small>
                            <?php elseif (empty($t['issuance_reference'])): ?>
                                —
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
