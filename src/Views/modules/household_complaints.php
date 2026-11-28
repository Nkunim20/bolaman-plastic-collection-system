<div class="grid-2">
    <section class="card">
        <div class="card-header"><h3>Report a Collection or Weighing Discrepancy</h3></div>
        <?php if (!$enabled): ?>
            <div class="info-banner">Household complaint submissions are currently disabled by Bolaman configuration.</div>
        <?php else: ?>
            <form method="post" action="/household/complaints" class="form-stack">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="complaint_type">Issue Category *</label>
                    <select id="complaint_type" name="complaint_type" required>
                        <option value="collection_delay">Missed or Delayed Collection</option>
                        <option value="weighing_discrepancy">Weighing Discrepancy</option>
                        <option value="schedule_change">Schedule Issue</option>
                        <option value="collector_conduct">Collector Service Feedback</option>
                        <option value="other">Other Operational Issue</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="request_id">Related Collection Request (Optional)</label>
                    <select id="request_id" name="request_id">
                        <option value="">— None / General —</option>
                        <?php foreach ($myRequests as $r): ?>
                            <option value="<?= (int) $r['request_id'] ?>"><?= e($r['request_reference']) ?> (<?= format_date($r['preferred_date']) ?> — <?= e($r['request_status']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="description">Details *</label>
                    <textarea id="description" name="description" rows="4" required placeholder="Describe the collection or weighing issue clearly..."></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Submit Report</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header"><h3>My Submitted Reports</h3></div>
        <?php if (empty($complaints)): ?>
            <div class="empty-state">No complaints or discrepancy reports submitted.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-compact">
                    <thead><tr><th>Ref</th><th>Type</th><th>Status</th><th>Resolution Notes</th></tr></thead>
                    <tbody>
                    <?php foreach ($complaints as $c): ?>
                        <tr>
                            <td><strong><?= e($c['complaint_reference']) ?></strong><br><small><?= format_date($c['created_at']) ?></small></td>
                            <td><?= e(ucwords(str_replace('_', ' ', $c['complaint_type']))) ?></td>
                            <td><?= status_badge($c['complaint_status']) ?></td>
                            <td><?= e($c['resolution_notes'] ?: $c['description']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
