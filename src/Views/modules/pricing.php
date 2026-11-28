<div class="info-banner mb-16">
    <strong>Historical Rate Preservation Policy:</strong> Rate Lookup Basis = <code><?= e($rateDateBasis) ?></code> | Approval Mode = <code><?= e($rateApprovalMode) ?></code>. Adding a new plastic purchase rate preserves all prior historical rates so previously finalized deliveries and payments never change retroactively.
</div>

<?php if ($canManageRates || $canManageCategories): ?>
<div class="grid-2 mb-16">
    <?php if ($canManageRates): ?>
    <section class="card">
        <div class="card-header"><h3>Publish New Plastic Purchase Rate</h3></div>
        <form method="post" action="/pricing/rates" class="form-stack">
            <?= csrf_field() ?>
            <div class="form-row">
                <div class="form-group">
                    <label for="rate_type">Rate Type *</label>
                    <select id="rate_type" name="rate_type" required>
                        <option value="collector_purchase">Collector Purchase Rate (Bolaman → Collector)</option>
                        <option value="plant_sale">Recycling Plant Sale Rate (Plant → Bolaman)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="category_id">Plastic Category *</label>
                    <select id="category_id" name="category_id" required>
                        <?php foreach ($categories as $c): if ($c['status'] !== 'active') continue; ?>
                            <option value="<?= (int) $c['category_id'] ?>"><?= e($c['category_code']) ?> — <?= e($c['category_name']) ?> (per <?= e($c['unit_of_measurement']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="rate_per_unit">Rate per Unit (<?= e($currency) ?>) *</label>
                    <input type="number" step="0.01" min="0.01" id="rate_per_unit" name="rate_per_unit" required placeholder="e.g. 2.80">
                </div>
                <div class="form-group">
                    <label for="currency">Currency</label>
                    <input type="text" id="currency" name="currency" value="<?= e($currency) ?>" maxlength="3">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="effective_from">Effective Start Date *</label>
                    <input type="datetime-local" id="effective_from" name="effective_from" required value="<?= date('Y-m-d\TH:i') ?>">
                </div>
                <div class="form-group">
                    <label for="effective_to">Effective End Date (Optional)</label>
                    <input type="datetime-local" id="effective_to" name="effective_to">
                </div>
            </div>
            <div class="form-group">
                <label for="notes">Rate Revision Justification</label>
                <input type="text" id="notes" name="notes" placeholder="e.g. Quarterly market adjustment">
            </div>
            <button type="submit" class="btn btn-primary">Save Plastic Purchase Rate</button>
        </form>
    </section>
    <?php endif; ?>

    <?php if ($canManageCategories): ?>
    <section class="card">
        <div class="card-header"><h3>Add Recyclable Plastic Category</h3></div>
        <form method="post" action="/pricing/categories" class="form-stack">
            <?= csrf_field() ?>
            <div class="form-row">
                <div class="form-group">
                    <label for="category_code">Category Code *</label>
                    <input type="text" id="category_code" name="category_code" required placeholder="e.g. PVC or PS">
                </div>
                <div class="form-group">
                    <label for="unit_of_measurement">Unit *</label>
                    <input type="text" id="unit_of_measurement" name="unit_of_measurement" value="kg" required>
                </div>
            </div>
            <div class="form-group">
                <label for="category_name">Category Name *</label>
                <input type="text" id="category_name" name="category_name" required placeholder="e.g. Rigid PP Crates">
            </div>
            <div class="form-group">
                <label for="description">Description</label>
                <textarea id="description" name="description" rows="2"></textarea>
            </div>
            <button type="submit" class="btn btn-outline">Add Plastic Category</button>
        </form>
    </section>
    <?php endif; ?>
</div>
<?php endif; ?>

<section class="card mb-16">
    <div class="card-header"><h3>Plastic Purchase Rates (Active &amp; Preserved History)</h3></div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Category</th><th>Rate Type</th><th>Rate</th><th>Effective From</th><th>Effective To</th><th>Status</th><th>Created / Approved By</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($rates as $r): ?>
                <tr>
                    <td><strong><?= e($r['category_code']) ?></strong> — <?= e($r['category_name']) ?></td>
                    <td>
                        <?php if (($r['rate_type'] ?? 'collector_purchase') === 'plant_sale'): ?>
                            <span class="badge badge-info">Plant Sale (Plant → Bolaman)</span>
                        <?php else: ?>
                            <span class="badge badge-neutral">Collector Purchase (Bolaman → Collector)</span>
                        <?php endif; ?>
                    </td>
                    <td><strong><?= format_money($r['rate_per_unit'], $r['currency']) ?> / <?= e($r['unit_of_measurement']) ?></strong></td>
                    <td><?= format_datetime($r['effective_from']) ?></td>
                    <td><?= $r['effective_to'] ? format_datetime($r['effective_to']) : 'Open-ended' ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td><?= e($r['created_by_name']) ?> / <?= e($r['approved_by_name'] ?: 'Pending') ?></td>
                    <td>
                        <?php if ($canManageRates && $r['status'] === 'pending_approval'): ?>
                            <form method="post" action="/pricing/rates/<?= (int) $r['rate_id'] ?>/approve">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-primary btn-sm">Approve</button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted text-sm"><?= e($r['notes'] ?: '—') ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <div class="card-header"><h3>Configured Recyclable Plastic Categories</h3></div>
    <div class="table-responsive">
        <table class="table table-compact">
            <thead><tr><th>Code</th><th>Name</th><th>Unit</th><th>Description</th><th>Status</th><?php if ($canManageCategories): ?><th>Action</th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($categories as $c): ?>
                <tr>
                    <td><strong><?= e($c['category_code']) ?></strong></td>
                    <td><?= e($c['category_name']) ?></td>
                    <td><?= e($c['unit_of_measurement']) ?></td>
                    <td><?= e($c['description']) ?></td>
                    <td><?= status_badge($c['status']) ?></td>
                    <?php if ($canManageCategories): ?>
                    <td>
                        <form method="post" action="/pricing/categories/<?= (int) $c['category_id'] ?>/status">
                            <?= csrf_field() ?>
                            <input type="hidden" name="status" value="<?= $c['status'] === 'active' ? 'inactive' : 'active' ?>">
                            <button type="submit" class="btn btn-secondary btn-sm"><?= $c['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
