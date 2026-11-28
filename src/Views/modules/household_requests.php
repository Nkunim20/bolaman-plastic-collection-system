<div class="grid-2">
    <section class="card">
        <div class="card-header"><h3>Submit New Plastic Collection Request</h3></div>
        <p class="text-muted mb-12">Ensure recyclable plastics are separated from general household waste before pickup. <a href="/guidelines">View separation guide</a>.</p>

        <form method="post" action="/household/requests" class="form-stack">
            <?= csrf_field() ?>
            <?= idempotency_field('create_request') ?>
            <div class="form-group">
                <label for="collection_address">Collection Address *</label>
                <input type="text" id="collection_address" name="collection_address" required value="<?= e($household['address'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="contact_number">Contact Number *</label>
                <input type="text" id="contact_number" name="contact_number" required value="<?= e($household['contact_number'] ?? $currentUser['phone']) ?>">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="preferred_date">Preferred Date *</label>
                    <input type="date" id="preferred_date" name="preferred_date" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>">
                </div>
                <div class="form-group">
                    <label for="preferred_time_window">Preferred Availability Window *</label>
                    <select id="preferred_time_window" name="preferred_time_window" required>
                        <option value="07:00 - 10:00">Morning (07:00 - 10:00)</option>
                        <option value="10:00 - 13:00">Midday (10:00 - 13:00)</option>
                        <option value="13:00 - 16:00">Afternoon (13:00 - 16:00)</option>
                        <option value="16:00 - 18:30">Late Afternoon (16:00 - 18:30)</option>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="estimated_quantity">Estimated Plastic Quantity (Optional)</label>
                    <input type="number" step="0.5" min="0.5" id="estimated_quantity" name="estimated_quantity" placeholder="e.g. 15">
                </div>
                <div class="form-group">
                    <label for="estimated_unit">Unit</label>
                    <select id="estimated_unit" name="estimated_unit">
                        <option value="kg">Kilograms (kg)</option>
                        <option value="sacks">Sacks / Bags</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label for="notes">Additional Instructions (Plastic types, gate code, etc.)</label>
                <textarea id="notes" name="notes" rows="2" placeholder="e.g. Two sacks of rinsed PET bottles and dry pure water sachets"></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Submit Plastic Collection Request</button>
        </form>
    </section>

    <section class="card">
        <div class="card-header"><h3>My Verified Plastic Quantities</h3></div>
        <?php if (empty($verifiedItems)): ?>
            <div class="empty-state">Verified quantities will appear here after your collected plastics are weighed at a Bolaman aggregation hub.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-compact">
                    <thead><tr><th>Delivery Ref</th><th>Date</th><th>Hub</th><th>Category</th><th>Verified Weight</th></tr></thead>
                    <tbody>
                    <?php foreach ($verifiedItems as $vi): ?>
                        <tr>
                            <td><?= e($vi['delivery_reference']) ?></td>
                            <td><?= format_date($vi['delivery_date']) ?></td>
                            <td><?= e($vi['point_name']) ?></td>
                            <td><?= e($vi['category_name']) ?></td>
                            <td><strong><?= format_weight($vi['verified_weight'], $vi['unit_of_measurement']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card mt-16">
    <div class="card-header"><h3>All My Collection Requests (<?= count($requests) ?>)</h3></div>
    <?php if (empty($requests)): ?>
        <div class="empty-state">You have not submitted any collection requests yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr><th>Request Ref</th><th>Schedule</th><th>Collector</th><th>Pickup / Delivery Ref</th><th>Verified Weight</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody>
                <?php foreach ($requests as $r): ?>
                    <tr>
                        <td><a href="/requests/<?= (int) $r['request_id'] ?>"><strong><?= e($r['request_reference']) ?></strong></a></td>
                        <td><?= format_date($r['scheduled_date'] ?: $r['preferred_date']) ?><br><small><?= e($r['scheduled_time_window'] ?: $r['preferred_time_window']) ?></small></td>
                        <td><?= $r['collector_name'] ? e($r['collector_name']) . '<br><small>' . e($r['collector_phone']) . '</small>' : '<span class="text-muted">Pending</span>' ?></td>
                        <td><?= e($r['collection_reference'] ?: '—') ?><br><small><?= e($r['delivery_reference'] ?: '') ?></small></td>
                        <td><?= (float) $r['verified_kg'] > 0 ? format_weight($r['verified_kg']) : '—' ?></td>
                        <td><?= status_badge($r['request_status']) ?></td>
                        <td>
                            <?php if (in_array($r['request_status'], ['pending', 'assigned'], true)): ?>
                                <form method="post" action="/household/requests/<?= (int) $r['request_id'] ?>/cancel" data-confirm="Cancel request <?= e($r['request_reference']) ?>?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="reason" value="Cancelled by household">
                                    <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
                                </form>
                            <?php else: ?>
                                <a href="/requests/<?= (int) $r['request_id'] ?>" class="link-sm">Details</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
