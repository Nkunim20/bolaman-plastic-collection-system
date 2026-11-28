<?php
$rateMap = [];
foreach ($activeRates as $ar) {
    $rateMap[(int) $ar['category_id']] = [
        'rate' => (float) $ar['rate_per_unit'],
        'currency' => $ar['currency'],
        'unit' => $ar['unit_of_measurement'],
    ];
}
?>
<?php if ($canRecord): ?>
<section class="card mb-16">
    <div class="card-header">
        <h3>Record Incoming Plastic Delivery &amp; Verified Weights</h3>
        <span class="badge badge-info">Multi-Category Weighing</span>
    </div>
    <?php if ($weighingSop): ?>
        <div class="info-banner mb-12"><strong>Weighing Procedure:</strong> <?= e($weighingSop) ?></div>
    <?php endif; ?>

    <?php if (empty($assignedPoints)): ?>
        <div class="alert alert-warning">You have no active aggregation point assignments. Contact Head of Operations.</div>
    <?php else: ?>
        <form method="post" action="/aggregation/deliveries" id="deliveryWeighingForm" data-rates='<?= e(json_encode($rateMap)) ?>' class="form-stack">
            <?= csrf_field() ?>
            <?= idempotency_field('record_delivery') ?>

            <div class="form-grid-3">
                <div class="form-group">
                    <label for="aggregation_point_id">Receiving Aggregation Point *</label>
                    <select id="aggregation_point_id" name="aggregation_point_id" required>
                        <?php foreach ($assignedPoints as $pt): ?>
                            <option value="<?= (int) $pt['aggregation_point_id'] ?>"><?= e($pt['name']) ?> (<?= e($pt['point_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="collector_id">Delivering Collector *</label>
                    <select id="collector_id" name="collector_id" required>
                        <option value="">— Select Collector —</option>
                        <?php foreach ($collectors as $c): ?>
                            <option value="<?= (int) $c['collector_id'] ?>"><?= e($c['full_name']) ?> (Default: <?= e($c['default_point_name'] ?: 'Any') ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="collection_id">Linked Household Pickup (Optional)</label>
                    <select id="collection_id" name="collection_id">
                        <option value="">— Direct / Multiple Source —</option>
                        <?php foreach ($pendingCollections as $pc): ?>
                            <option value="<?= (int) $pc['collection_id'] ?>" data-collector="<?= (int) $pc['collector_id'] ?>">
                                <?= e($pc['collection_reference']) ?> — <?= e($pc['collector_name']) ?> (<?= e($pc['household_name']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="scale_reference">Scale ID / Calibration Ref</label>
                    <input type="text" id="scale_reference" name="scale_reference" placeholder="e.g. SCALE-MAD-01">
                </div>
                <div class="form-group">
                    <label for="expected_weight">Expected Weight (kg, Optional)</label>
                    <input type="number" step="0.01" min="0" id="expected_weight" name="expected_weight" placeholder="e.g. 25.00">
                </div>
                <div class="form-group">
                    <label for="rejection_reason">Rejected / Contaminated Notes</label>
                    <input type="text" id="rejection_reason" name="rejection_reason" placeholder="e.g. Wet labels / non-plastic removed">
                </div>
            </div>

            <div class="weighing-items-box mt-12">
                <div class="card-header">
                    <h4>Classified Plastic Categories &amp; Verified Weights</h4>
                    <button type="button" class="btn btn-outline btn-sm" id="addWeighingRowBtn">+ Add Plastic Category</button>
                </div>
                <div id="weighingRows">
                    <div class="weighing-row">
                        <select name="item_category_id[]" class="cat-select" required>
                            <option value="">— Plastic Category —</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['category_id'] ?>">
                                    <?= e($cat['category_code']) ?> — <?= e($cat['category_name']) ?>
                                    (<?= isset($rateMap[(int) $cat['category_id']]) ? format_money($rateMap[(int) $cat['category_id']]['rate'], $rateMap[(int) $cat['category_id']]['currency']) . '/' . $cat['unit_of_measurement'] : 'No active rate' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" step="0.01" min="0.01" name="item_verified_weight[]" class="weight-input" required placeholder="Verified kg">
                        <input type="number" step="0.01" min="0" name="item_rejected_weight[]" placeholder="Rejected kg (0)">
                        <input type="text" name="item_notes[]" placeholder="Item notes">
                        <span class="row-value-preview"><?= e($currency) ?> 0.00</span>
                        <button type="button" class="btn btn-danger btn-sm remove-row-btn" title="Remove row">&times;</button>
                    </div>
                </div>
                <div class="weighing-totals">
                    <span>Total Verified Weight: <strong id="totalWeightPreview">0.00 kg</strong></span>
                    <span>Estimated Payable Value: <strong id="totalValuePreview"><?= e($currency) ?> 0.00</strong></span>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="discrepancy_notes">Expected vs. Received Discrepancy Notes</label>
                    <input type="text" id="discrepancy_notes" name="discrepancy_notes" placeholder="Document any discrepancy clearly">
                </div>
                <div class="form-group">
                    <label for="action_mode">Submission Mode</label>
                    <select id="action_mode" name="action_mode">
                        <option value="finalize">Confirm &amp; Finalize Verified Weights Now</option>
                        <option value="draft">Save as Weighing Draft (Finalize Later)</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" data-confirm="Confirm these classified weights? Finalized weights lock the approved rate and cannot be directly edited afterward.">Record &amp; Save Delivery</button>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
    <div class="card-header"><h3>Recorded Plastic Deliveries (<?= count($deliveries) ?>)</h3></div>
    <?php if (empty($deliveries)): ?>
        <div class="empty-state">No plastic deliveries recorded at your assigned aggregation points yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Delivery Ref</th><th>Date</th><th>Hub</th><th>Collector</th><th>Household / Source</th><th>Verified Weight</th><th>Value</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($deliveries as $d): ?>
                    <tr>
                        <td><a href="/deliveries/<?= (int) $d['delivery_id'] ?>"><strong><?= e($d['delivery_reference']) ?></strong></a></td>
                        <td><?= format_datetime($d['delivery_date']) ?></td>
                        <td><?= e($d['point_name']) ?> <?= $d['is_alternative_point'] ? '<span class="badge badge-info">Alt Hub</span>' : '' ?></td>
                        <td><?= e($d['collector_name']) ?></td>
                        <td><?= e($d['household_name'] ?: ($d['collection_reference'] ?: 'Multiple / Direct')) ?></td>
                        <td><?= format_weight($d['total_weight']) ?></td>
                        <td><strong><?= format_money($d['total_value'], $currency) ?></strong></td>
                        <td><?= status_badge($d['delivery_status']) ?></td>
                        <td>
                            <a href="/deliveries/<?= (int) $d['delivery_id'] ?>" class="link-sm">Inspect</a>
                            <?php if ($canRecord && $d['delivery_status'] === 'weighing'): ?>
                                <form method="post" action="/aggregation/deliveries/<?= (int) $d['delivery_id'] ?>/finalize" class="inline-block" data-confirm="Finalize verified weights for <?= e($d['delivery_reference']) ?>?">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-primary btn-sm">Finalize</button>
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
