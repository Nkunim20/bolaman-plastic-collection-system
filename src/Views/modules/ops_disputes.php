<section class="card mb-16">
    <div class="card-header"><h3>Authorized Finalized-Record Correction Requests (<?= count($corrections) ?>)</h3></div>
    <p class="text-muted mb-12">Finalized verified weights and financial records cannot be silently edited. Every approved correction updates the record transparently with full before/after audit logging.</p>
    <?php if (empty($corrections)): ?>
        <div class="empty-state">No finalized-record correction requests pending or recorded.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Ref</th><th>Target</th><th>Requested By</th><th>Reason &amp; Proposed Change</th><th>Status</th><th>Decision</th></tr></thead>
                <tbody>
                <?php foreach ($corrections as $cr): ?>
                    <tr>
                        <td><strong><?= e($cr['correction_reference']) ?></strong><br><small><?= format_datetime($cr['created_at']) ?></small></td>
                        <td><?= e($cr['entity_type']) ?> #<?= (int) $cr['entity_id'] ?></td>
                        <td><?= e($cr['requested_by_name']) ?></td>
                        <td><?= e($cr['reason']) ?><br><code><?= e($cr['proposed_changes']) ?></code></td>
                        <td><?= status_badge($cr['status']) ?></td>
                        <td>
                            <?php if ($cr['status'] === 'pending'): ?>
                                <form method="post" action="/ops/corrections/<?= (int) $cr['correction_id'] ?>/review" class="inline-form">
                                    <?= csrf_field() ?>
                                    <select name="decision">
                                        <option value="approved">Approve &amp; Apply</option>
                                        <option value="rejected">Reject</option>
                                    </select>
                                    <input type="text" name="review_notes" required placeholder="Audit review notes">
                                    <button type="submit" class="btn btn-primary btn-sm" data-confirm="Finalize this correction decision?">Submit</button>
                                </form>
                            <?php else: ?>
                                <small><?= e($cr['reviewed_by_name'] ?: '') ?>: <?= e($cr['review_notes'] ?: '') ?></small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card mb-16">
    <div class="card-header"><h3>Household Operational Complaints (<?= count($complaints) ?>)</h3></div>
    <?php if (empty($complaints)): ?>
        <div class="empty-state">No household operational complaints recorded.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Ref</th><th>Submitted By</th><th>Type / Request</th><th>Description</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($complaints as $c): ?>
                    <tr>
                        <td><strong><?= e($c['complaint_reference']) ?></strong><br><small><?= format_date($c['created_at']) ?></small></td>
                        <td><?= e($c['submitted_by_name']) ?></td>
                        <td><?= e(ucwords(str_replace('_', ' ', $c['complaint_type']))) ?><br><small><?= e($c['request_reference'] ?: '—') ?></small></td>
                        <td><?= e($c['description']) ?></td>
                        <td><?= status_badge($c['complaint_status']) ?></td>
                        <td>
                            <?php if (in_array($c['complaint_status'], ['open','under_review'], true)): ?>
                                <form method="post" action="/ops/complaints/<?= (int) $c['complaint_id'] ?>/resolve" class="inline-form">
                                    <?= csrf_field() ?>
                                    <select name="complaint_status">
                                        <option value="under_review">Under Review</option>
                                        <option value="resolved">Resolved</option>
                                        <option value="dismissed">Dismissed</option>
                                    </select>
                                    <input type="text" name="resolution_notes" required placeholder="Resolution notes">
                                    <button type="submit" class="btn btn-primary btn-sm">Update</button>
                                </form>
                            <?php else: ?>
                                <small><?= e($c['resolution_notes'] ?: '—') ?></small>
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
    <div class="card-header"><h3>Collector Pricing, Weight &amp; Payment Disputes (<?= count($disputes) ?>)</h3></div>
    <?php if (empty($disputes)): ?>
        <div class="empty-state">No collector disputes recorded.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-compact">
                <thead><tr><th>Ref</th><th>Raised By</th><th>Type</th><th>Description</th><th>Status</th><th>Resolve</th></tr></thead>
                <tbody>
                <?php foreach ($disputes as $d): ?>
                    <tr>
                        <td><strong><?= e($d['dispute_reference']) ?></strong></td>
                        <td><?= e($d['raised_by_name']) ?></td>
                        <td><?= e(ucfirst($d['dispute_type'])) ?> (<?= e($d['delivery_reference'] ?: $d['payment_reference'] ?: '—') ?>)</td>
                        <td><?= e($d['description']) ?></td>
                        <td><?= status_badge($d['dispute_status']) ?></td>
                        <td>
                            <?php if (in_array($d['dispute_status'], ['open','under_review'], true)): ?>
                                <form method="post" action="/disputes/<?= (int) $d['dispute_id'] ?>/resolve" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="return_to" value="/ops/disputes">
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
