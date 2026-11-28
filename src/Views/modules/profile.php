<div class="grid-2">
    <section class="card">
        <div class="card-header"><h3>Account &amp; Profile Settings</h3></div>
        <p class="text-muted mb-12">Role: <strong><?= e($currentUser['role_display_name']) ?></strong> (Role assignments cannot be changed by yourself).</p>

        <form method="post" action="/profile" class="form-stack">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="full_name">Full Name *</label>
                <input type="text" id="full_name" name="full_name" required value="<?= e($currentUser['full_name']) ?>">
            </div>
            <div class="form-group">
                <label>Email / Username</label>
                <input type="text" disabled value="<?= e($currentUser['email']) ?> (<?= e($currentUser['username']) ?>)">
            </div>
            <div class="form-group">
                <label for="phone">Phone Number *</label>
                <input type="text" id="phone" name="phone" required value="<?= e($currentUser['phone']) ?>">
            </div>

            <?php if ($household): ?>
                <div class="form-group">
                    <label for="address">Household Collection Address *</label>
                    <input type="text" id="address" name="address" required value="<?= e($household['address']) ?>">
                </div>
                <div class="form-group">
                    <label for="area">Area / Neighbourhood *</label>
                    <input type="text" id="area" name="area" required value="<?= e($household['area']) ?>">
                </div>
                <div class="form-group">
                    <label for="contact_number">Collection Contact Number</label>
                    <input type="text" id="contact_number" name="contact_number" value="<?= e($household['contact_number']) ?>">
                </div>
                <div class="form-group">
                    <label for="additional_location_details">Additional Location / Gate Details</label>
                    <textarea id="additional_location_details" name="additional_location_details" rows="2"><?= e($household['additional_location_details']) ?></textarea>
                </div>
            <?php endif; ?>

            <hr class="divider">
            <h4>Change Password (Optional)</h4>
            <div class="form-group">
                <label for="current_password">Current Password</label>
                <div class="password-field">
                    <input type="password" id="current_password" name="current_password" autocomplete="current-password" placeholder="Enter current password">
                    <button type="button" class="password-toggle-btn" data-target="current_password" aria-label="Show password" aria-pressed="false" title="Show password"></button>
                </div>
            </div>
            <div class="form-group">
                <label for="new_password">New Password (min 8 chars)</label>
                <div class="password-field">
                    <input type="password" id="new_password" name="new_password" minlength="8" autocomplete="new-password" placeholder="Enter new password">
                    <button type="button" class="password-toggle-btn" data-target="new_password" aria-label="Show password" aria-pressed="false" title="Show password"></button>
                </div>
            </div>

            <div class="btn-group mt-4">
                <button type="submit" class="btn btn-primary">Save Profile Changes</button>
                <a href="/dashboard" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </section>

    <section class="card">
        <div class="card-header"><h3>Role Assignment Details</h3></div>
        <?php if ($collector): ?>
            <dl class="detail-list">
                <dt>Assigned Collection Area</dt><dd><?= e($collector['assigned_area'] ?: 'Unassigned') ?></dd>
                <dt>Default Aggregation Point</dt><dd><?= e($collector['default_point_name'] ?: 'None') ?> (<?= e($collector['default_point_address'] ?: '—') ?>)</dd>
                <dt>Collector Engagement Type</dt><dd><?= e(ucfirst($collector['collector_type'])) ?></dd>
                <dt>Current Availability</dt><dd><?= status_badge($collector['availability_status']) ?></dd>
            </dl>
        <?php elseif ($plant): ?>
            <dl class="detail-list">
                <dt>Organization / Plant Name</dt><dd><?= e($plant['plant_name']) ?></dd>
                <dt>Plant Address</dt><dd><?= e($plant['address']) ?></dd>
                <dt>Contact Information</dt><dd><?= e($plant['contact_information']) ?></dd>
                <dt>Status</dt><dd><?= status_badge($plant['status']) ?></dd>
            </dl>
        <?php elseif (!empty($assignedPoints)): ?>
            <h4>Assigned Aggregation Points</h4>
            <ul class="mt-8">
                <?php foreach ($assignedPoints as $pt): ?>
                    <li><strong><?= e($pt['name']) ?></strong> (<?= e($pt['point_code']) ?>) — <?= e($pt['address']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="text-muted">Account created <?= format_datetime($currentUser['created_at']) ?>. Status: <?= status_badge($currentUser['account_status']) ?>.</p>
        <?php endif; ?>
    </section>
</div>
