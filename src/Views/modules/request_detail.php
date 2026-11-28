<?php
$stageOrder = ['pending' => 1, 'assigned' => 2, 'accepted' => 2, 'scheduled' => 3, 'on_the_way' => 3, 'collected' => 4, 'delivered' => 5];
$curStage = $stageOrder[$req['request_status']] ?? 0;
$stages = [1 => 'Request Sent', 2 => 'Collector Assigned', 3 => 'Pickup Scheduled', 4 => 'Plastics Collected', 5 => 'Verified at Hub'];
?>
<div class="mb-12">
    <button type="button" class="btn btn-secondary btn-sm" onclick="window.history.back()">← Go Back</button>
</div>

<section class="card">
    <div class="card-header">
        <h3>Collection Request <?= e($req['request_reference']) ?></h3>
        <?= status_badge($req['request_status']) ?>
    </div>
    <?php if ($curStage > 0): ?>
    <div class="stepper mb-16">
        <?php foreach ($stages as $num => $lbl):
            $cls = $num < $curStage ? 'done' : ($num === $curStage ? 'current' : '');
        ?>
            <div class="step-item <?= $cls ?>">
                <span class="step-num"><?= $num < $curStage ? '✓' : $num ?></span>
                <span class="step-label"><?= e($lbl) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <dl class="detail-grid">
        <div><dt>Household</dt><dd><?= e($req['household_name']) ?> (<?= e($req['area']) ?>)</dd></div>
        <div><dt>Collection Address</dt><dd><?= e($req['collection_address']) ?></dd></div>
        <div><dt>Contact Number</dt><dd><?= e($req['contact_number']) ?></dd></div>
        <div><dt>Preferred Date / Window</dt><dd><?= format_date($req['preferred_date']) ?> (<?= e($req['preferred_time_window']) ?>)</dd></div>
        <div><dt>Scheduled Date / Window</dt><dd><?= $req['scheduled_date'] ? format_date($req['scheduled_date']) . ' (' . e($req['scheduled_time_window']) . ')' : 'Not scheduled yet' ?></dd></div>
        <div><dt>Estimated Plastics</dt><dd><?= $req['estimated_quantity'] ? format_weight($req['estimated_quantity'], $req['estimated_unit']) : 'Not specified' ?></dd></div>
        <div><dt>Assigned Collector</dt><dd><?= $req['collector_name'] ? e($req['collector_name']) . ' (' . e($req['collector_phone']) . ')' : 'Pending assignment' ?></dd></div>
        <div><dt>Pickup Record</dt><dd><?= $req['collection_reference'] ? e($req['collection_reference']) . ' — ' . format_datetime($req['collection_date']) : 'Not collected yet' ?></dd></div>
        <div><dt>Aggregation Delivery</dt><dd><?= $req['delivery_reference'] ? e($req['delivery_reference']) . ' (' . e($req['delivery_status']) . ')' : 'Pending aggregation delivery' ?></dd></div>
        <div><dt>Instructions / Notes</dt><dd><?= e($req['notes'] ?: 'None') ?></dd></div>
    </dl>
</section>

<?php if (!empty($deliveryItems)): ?>
<section class="card mt-16">
    <div class="card-header"><h3>Verified Plastic Breakdown at Aggregation Point</h3></div>
    <table class="table">
        <thead><tr><th>Category</th><th>Verified Weight</th><th>Rejected Weight</th><th>Weighing Notes</th></tr></thead>
        <tbody>
        <?php foreach ($deliveryItems as $di): ?>
            <tr>
                <td><strong><?= e($di['category_code']) ?></strong> — <?= e($di['category_name']) ?></td>
                <td><?= format_weight($di['verified_weight'], $di['unit_of_measurement']) ?></td>
                <td><?= format_weight($di['rejected_weight'], $di['unit_of_measurement']) ?></td>
                <td><?= e($di['weighing_notes'] ?: '—') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>
