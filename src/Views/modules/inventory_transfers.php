<div class="grid-2 mb-16">
    <?php if ($canCreateBatch): ?>
    <section class="card">
        <div class="card-header"><h3>Create Inventory Batch from Verified Deliveries</h3></div>
        <?php if (empty($unbatchedItems)): ?>
            <div class="empty-state">All verified delivery items at your assigned hubs have been allocated to inventory batches.</div>
        <?php else: ?>
            <form method="post" action="/inventory/batches" class="form-stack">
                <?= csrf_field() ?>
                <?= idempotency_field('create_batch') ?>
                <div class="form-row">
                    <div class="form-group">
                        <label for="batch_point_id">Aggregation Point *</label>
                        <select id="batch_point_id" name="aggregation_point_id" required>
                            <?php foreach ($assignedPoints as $pt): ?>
                                <option value="<?= (int) $pt['aggregation_point_id'] ?>"><?= e($pt['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="batch_category_id">Plastic Category *</label>
                        <select id="batch_category_id" name="category_id" required>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= (int) $c['category_id'] ?>"><?= e($c['category_code']) ?> — <?= e($c['category_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-compact">
                        <thead><tr><th>Pick</th><th>Delivery</th><th>Hub</th><th>Category</th><th>Unbatched kg</th></tr></thead>
                        <tbody>
                        <?php foreach ($unbatchedItems as $u): ?>
                            <tr>
                                <td><input type="checkbox" name="delivery_item_ids[]" value="<?= (int) $u['delivery_item_id'] ?>"></td>
                                <td><?= e($u['delivery_reference']) ?></td>
                                <td><?= e($u['aggregation_point_name']) ?></td>
                                <td><strong><?= e($u['category_code']) ?></strong></td>
                                <td><?= format_weight($u['unbatched_weight']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="form-group">
                    <label for="batch_notes">Batch / Baling Notes</label>
                    <input type="text" id="batch_notes" name="notes" placeholder="e.g. Compressed PET bales ready for Tema dispatch">
                </div>
                <button type="submit" class="btn btn-primary">Create Inventory Batch</button>
            </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="card">
        <div class="card-header">
            <h3>Dispatch Batch to Recycling Plant</h3>
            <span class="badge badge-info">Over-Dispatch Blocked</span>
        </div>
        <?php $dispatchable = array_values(array_filter($batches, static fn($b) => (float) $b['available_weight'] > 0.001)); ?>
        <?php if (empty($dispatchable)): ?>
            <div class="empty-state">No batches with available stock ready for dispatch.</div>
        <?php else: ?>
            <form method="post" action="/inventory/transfers" class="form-stack">
                <?= csrf_field() ?>
                <?= idempotency_field('dispatch_transfer') ?>
                <div class="form-group">
                    <label for="dispatch_batch_id">Source Inventory Batch *</label>
                    <select id="dispatch_batch_id" name="batch_id" required>
                        <?php foreach ($dispatchable as $b): ?>
                            <option value="<?= (int) $b['batch_id'] ?>" data-available="<?= (float) $b['available_weight'] ?>">
                                <?= e($b['batch_reference']) ?> — <?= e($b['category_code']) ?> at <?= e($b['point_name']) ?> (Avail: <?= format_weight($b['available_weight']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="recycling_plant_id">Destination Recycling Plant *</label>
                    <select id="recycling_plant_id" name="recycling_plant_id" required>
                        <?php foreach ($plants as $p): ?>
                            <option value="<?= (int) $p['recycling_plant_id'] ?>"><?= e($p['plant_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="dispatched_weight">Quantity to Dispatch (kg) *</label>
                        <input type="number" step="0.01" min="0.01" id="dispatched_weight" name="dispatched_weight" required placeholder="Cannot exceed available stock">
                        <span class="field-hint" id="dispatchStockHint">Select a batch to see max available stock.</span>
                    </div>
                    <div class="form-group">
                        <label for="transport_details">Truck / Driver Details</label>
                        <input type="text" id="transport_details" name="transport_details" placeholder="e.g. Truck GW-4421-24">
                    </div>
                </div>
                <div class="form-group">
                    <label for="transfer_notes">Dispatch Notes</label>
                    <input type="text" id="transfer_notes" name="notes" placeholder="Waybill or seal number">
                </div>
                <button type="submit" class="btn btn-primary" data-confirm="Dispatch this plastic batch quantity? Available stock will be deducted atomically.">Dispatch Transfer</button>
            </form>
        <?php endif; ?>
    </section>
</div>

<section class="card mb-16">
    <div class="card-header"><h3>Inventory Batches (<?= count($batches) ?>)</h3></div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Batch Ref</th><th>Hub</th><th>Category</th><th>Total Stock</th><th>Available Stock</th><th>Status</th><th>Created</th></tr></thead>
            <tbody>
            <?php foreach ($batches as $b): ?>
                <tr>
                    <td><strong><?= e($b['batch_reference']) ?></strong></td>
                    <td><?= e($b['point_name']) ?></td>
                    <td><strong><?= e($b['category_code']) ?></strong> — <?= e($b['category_name']) ?></td>
                    <td><?= format_weight($b['total_weight'], $b['unit_of_measurement']) ?></td>
                    <td><strong><?= format_weight($b['available_weight'], $b['unit_of_measurement']) ?></strong></td>
                    <td><?= status_badge($b['batch_status']) ?></td>
                    <td><?= format_datetime($b['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <div class="card-header"><h3>Dispatched Transfers &amp; Recycling Plant Confirmations (<?= count($transfers) ?>)</h3></div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Transfer Ref</th><th>Batch / Category</th><th>Destination Plant</th><th>Dispatched</th><th>Plant Received</th><th>Discrepancy</th><th>Status</th><th>Slip</th></tr></thead>
            <tbody>
            <?php foreach ($transfers as $t): ?>
                <tr>
                    <td><strong><?= e($t['transfer_reference']) ?></strong><br><small><?= format_datetime($t['dispatch_date']) ?></small></td>
                    <td><?= e($t['batch_reference']) ?><br><small><?= e($t['category_name']) ?></small></td>
                    <td><?= e($t['plant_name']) ?></td>
                    <td><?= format_weight($t['dispatched_weight']) ?></td>
                    <td><?= $t['received_weight'] !== null ? format_weight($t['received_weight']) : 'Pending' ?></td>
                    <td><?= $t['discrepancy_weight'] !== null ? sprintf('%+.2f kg', (float) $t['discrepancy_weight']) : '—' ?></td>
                    <td><?= status_badge($t['transfer_status']) ?></td>
                    <td><a href="/transfers/<?= (int) $t['transfer_id'] ?>/confirmation" class="link-sm">Confirmation</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
