<div class="grid-2 mb-16">
    <section class="card">
        <div class="card-header"><h3>Update My Availability Status</h3></div>
        <form method="post" action="/collector/availability" class="form-stack">
            <?= csrf_field() ?>
            <div class="form-row">
                <div class="form-group">
                    <label for="availability_status">Availability *</label>
                    <select id="availability_status" name="availability_status">
                        <?php foreach (['available' => 'Available for Assignment', 'busy' => 'Busy on Route', 'unavailable' => 'Unavailable Today', 'on_leave' => 'On Leave'] as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= ($collector['availability_status'] ?? '') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="availability_notes">Notes (Vehicle, Hours)</label>
                    <input type="text" id="availability_notes" name="availability_notes" value="<?= e($collector['availability_notes'] ?? '') ?>">
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Update Availability</button>
        </form>
    </section>

    <section class="card">
        <div class="card-header"><h3>Assigned &amp; Authorized Aggregation Points</h3></div>
        <p><strong>Default Hub:</strong> <?= e($collector['default_point_name'] ?: 'Not set') ?> (<?= e($collector['default_point_address'] ?: '—') ?>)</p>
        <p class="mt-8 text-muted">Authorized Active Aggregation Points (deliveries to alternative points are recorded transparently at weighing):</p>
        <div class="pill-list mt-8">
            <?php foreach ($altPoints as $pt): ?>
                <span class="collector-chip"><?= e($pt['name']) ?> (<?= e($pt['area']) ?>)</span>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<section class="card">
    <div class="card-header"><h3>My Assigned Collection Requests (<?= count($requests) ?>)</h3></div>
    <p class="text-muted mb-12">Reminder: Mark a request as <strong>Collected</strong> only after physically picking up the separated plastics from the household. Verified weights and delivery status are confirmed separately by aggregation staff.</p>
    <?php if (empty($requests)): ?>
        <div class="empty-state">You have no collection assignments yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Request Ref</th><th>Household &amp; Address</th><th>Schedule</th><th>Status</th><th>Update Progress</th></tr></thead>
                <tbody>
                <?php foreach ($requests as $r): ?>
                    <tr>
                        <td>
                            <a href="/requests/<?= (int) $r['request_id'] ?>"><strong><?= e($r['request_reference']) ?></strong></a>
                            <?php if ($r['collection_reference']): ?><br><small>Pickup: <?= e($r['collection_reference']) ?></small><?php endif; ?>
                        </td>
                        <td>
                            <strong><?= e($r['household_name']) ?></strong> (<?= e($r['contact_number']) ?>)<br>
                            <small><?= e($r['collection_address']) ?> — <?= e($r['area']) ?></small>
                            <?php if ($r['additional_location_details']): ?><br><small class="text-muted">Landmark: <?= e($r['additional_location_details']) ?></small><?php endif; ?>
                            <?php if ($r['notes']): ?><br><small class="text-muted">Note: <?= e($r['notes']) ?></small><?php endif; ?>
                        </td>
                        <td><?= format_date($r['scheduled_date'] ?: $r['preferred_date']) ?><br><small><?= e($r['scheduled_time_window'] ?: $r['preferred_time_window']) ?></small></td>
                        <td><?= status_badge($r['request_status']) ?></td>
                        <td>
                            <?php if ($r['request_status'] === 'assigned'): ?>
                                <div class="form-stack" style="gap:8px;min-width:250px">
                                    <form method="post" action="/collector/requests/<?= (int) $r['request_id'] ?>/progress" class="inline-form">
                                        <?= csrf_field() ?>
                                        <?= idempotency_field('col_accept_' . $r['request_id']) ?>
                                        <input type="hidden" name="target_status" value="accepted">
                                        <button type="submit" class="btn btn-primary btn-sm">✓ Accept Assignment</button>
                                    </form>
                                    <form method="post" action="/collector/requests/<?= (int) $r['request_id'] ?>/decline" class="inline-form" data-confirm="Decline assignment <?= e($r['request_reference']) ?>? It will be returned to Head of Operations for another available collector.">
                                        <?= csrf_field() ?>
                                        <?= idempotency_field('col_decline_' . $r['request_id']) ?>
                                        <input type="text" name="decline_reason" required placeholder="Reason if declining..." style="min-width:150px">
                                        <button type="submit" class="btn btn-danger btn-sm">✕ Decline</button>
                                    </form>
                                </div>
                            <?php elseif (in_array($r['request_status'], ['accepted','scheduled','on_the_way'], true)): ?>
                                <form method="post" action="/collector/requests/<?= (int) $r['request_id'] ?>/progress" class="inline-form">
                                    <?= csrf_field() ?>
                                    <?= idempotency_field('col_prog_' . $r['request_id']) ?>
                                    <select name="target_status" required>
                                        <?php if ($r['request_status'] === 'accepted'): ?><option value="scheduled">Confirm Scheduled</option><?php endif; ?>
                                        <?php if (in_array($r['request_status'], ['accepted','scheduled'], true)): ?><option value="on_the_way">On the Way</option><?php endif; ?>
                                        <option value="collected">Mark Collected (Plastics Picked Up)</option>
                                    </select>
                                    <input type="text" name="notes" placeholder="Pickup notes (optional)">
                                    <button type="submit" class="btn btn-primary btn-sm">Update</button>
                                </form>
                                <?php if (in_array($r['request_status'], ['accepted','scheduled'], true)): ?>
                                    <form method="post" action="/collector/requests/<?= (int) $r['request_id'] ?>/decline" class="inline-form mt-4" data-confirm="Release assignment <?= e($r['request_reference']) ?> back to Operations?">
                                        <?= csrf_field() ?>
                                        <?= idempotency_field('col_release_' . $r['request_id']) ?>
                                        <input type="text" name="decline_reason" required placeholder="Reason to release...">
                                        <button type="submit" class="btn btn-secondary btn-sm">Decline / Release</button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-muted text-sm"><?= $r['request_status'] === 'collected' ? 'Deliver to aggregation hub' : 'Completed' ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
