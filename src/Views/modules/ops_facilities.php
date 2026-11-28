<div class="grid-2 mb-16">
    <section class="card">
        <div class="card-header"><h3>Add Aggregation Point</h3></div>
        <form method="post" action="/ops/points" class="form-stack">
            <?= csrf_field() ?>
            <div class="form-row">
                <div class="form-group"><label>Point Code *</label><input type="text" name="point_code" required placeholder="e.g. AGG-KUM-01"></div>
                <div class="form-group"><label>Area *</label><input type="text" name="area" required placeholder="e.g. Kumasi"></div>
            </div>
            <div class="form-group"><label>Hub Name *</label><input type="text" name="name" required placeholder="e.g. Adum Plastic Aggregation Hub"></div>
            <div class="form-group"><label>Street Address *</label><input type="text" name="address" required></div>
            <div class="form-group"><label>Contact Phone</label><input type="text" name="contact_phone"></div>
            <button type="submit" class="btn btn-primary btn-sm">Create Aggregation Point</button>
        </form>
    </section>

    <section class="card">
        <div class="card-header"><h3>Assign Aggregator to Aggregation Point</h3></div>
        <form method="post" action="/ops/aggregator-assignments" class="form-stack">
            <?= csrf_field() ?>
            <div class="form-group">
                <label>Aggregator Staff *</label>
                <select name="aggregator_id" required>
                    <?php foreach ($aggregators as $a): ?>
                        <option value="<?= (int) $a['aggregator_id'] ?>"><?= e($a['full_name']) ?> (<?= e($a['email']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Aggregation Point *</label>
                <select name="aggregation_point_id" required>
                    <?php foreach ($points as $pt): ?>
                        <option value="<?= (int) $pt['aggregation_point_id'] ?>"><?= e($pt['point_code']) ?> — <?= e($pt['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Assign Hub Responsibility</button>
        </form>

        <h4 class="mt-16">Current Aggregator Assignments</h4>
        <div class="table-responsive mt-8">
            <table class="table table-compact">
                <thead><tr><th>Aggregator</th><th>Assigned Hubs</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($aggregators as $a): ?>
                    <tr><td><?= e($a['full_name']) ?></td><td><?= e($a['assigned_points'] ?: 'None') ?></td><td><?= status_badge($a['account_status']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<section class="card mb-16">
    <div class="card-header"><h3>Collector Default Aggregation Points &amp; Areas</h3></div>
    <p class="text-muted mb-12">Collectors have a default aggregation point, while authorized alternative hubs remain permitted when configured.</p>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Collector</th><th>Status</th><th>Availability</th><th>Assigned Area &amp; Default Hub</th></tr></thead>
            <tbody>
            <?php foreach ($collectors as $c): ?>
                <tr>
                    <td><strong><?= e($c['full_name']) ?></strong></td>
                    <td><?= status_badge($c['account_status']) ?></td>
                    <td><?= status_badge($c['availability_status']) ?></td>
                    <td>
                        <form method="post" action="/ops/collectors/<?= (int) $c['collector_id'] ?>/defaults" class="inline-form">
                            <?= csrf_field() ?>
                            <input type="text" name="assigned_area" value="<?= e($c['assigned_area']) ?>" placeholder="Collection area">
                            <select name="default_aggregation_point_id">
                                <option value="">— No Fixed Default —</option>
                                <?php foreach ($points as $pt): ?>
                                    <option value="<?= (int) $pt['aggregation_point_id'] ?>" <?= (int) $c['default_aggregation_point_id'] === (int) $pt['aggregation_point_id'] ? 'selected' : '' ?>><?= e($pt['name']) ?></option>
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
</section>

<section class="card">
    <div class="card-header"><h3>Partner Recycling Plants</h3></div>
    <div class="table-responsive">
        <table class="table table-compact">
            <thead><tr><th>Plant Name</th><th>Address</th><th>Contact</th><th>Account User</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($plants as $p): ?>
                <tr>
                    <td><strong><?= e($p['plant_name']) ?></strong></td>
                    <td><?= e($p['address']) ?></td>
                    <td><?= e($p['contact_information']) ?></td>
                    <td><?= e($p['contact_user']) ?> (<?= e($p['email']) ?>)</td>
                    <td><?= status_badge($p['account_status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
