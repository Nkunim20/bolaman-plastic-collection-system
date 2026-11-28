<section class="card mb-16">
    <div class="card-header"><h3>Configurable Business Policies &amp; System Settings</h3></div>
    <p class="text-muted mb-12">Operational policies that remain subject to Bolaman management confirmation are configurable here without modifying code. All updates are recorded in the audit trail.</p>

    <form method="post" action="/admin/settings" class="form-stack">
        <?= csrf_field() ?>
        <div class="table-responsive">
            <table class="table table-compact">
                <thead><tr><th>Category</th><th>Setting</th><th>Description</th><th>Value</th></tr></thead>
                <tbody>
                <?php foreach ($settings as $key => $s):
                    $editable = $isAdmin || (bool) $s['ops_editable'];
                ?>
                    <tr>
                        <td><span class="badge badge-neutral"><?= e(ucfirst($s['category'])) ?></span></td>
                        <td><code><?= e($key) ?></code></td>
                        <td><?= e($s['description']) ?></td>
                        <td>
                            <?php if (!$editable): ?>
                                <input type="text" disabled value="<?= e($s['setting_value']) ?>">
                            <?php elseif ($s['setting_type'] === 'bool'): ?>
                                <select name="settings[<?= e($key) ?>]">
                                    <option value="true" <?= $s['setting_value'] === 'true' ? 'selected' : '' ?>>Enabled (true)</option>
                                    <option value="false" <?= $s['setting_value'] !== 'true' ? 'selected' : '' ?>>Disabled (false)</option>
                                </select>
                            <?php elseif (strlen((string) $s['setting_value']) > 80): ?>
                                <textarea name="settings[<?= e($key) ?>]" rows="2"><?= e($s['setting_value']) ?></textarea>
                            <?php else: ?>
                                <input type="text" name="settings[<?= e($key) ?>]" value="<?= e($s['setting_value']) ?>">
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <button type="submit" class="btn btn-primary">Save Configuration Changes</button>
    </form>
</section>

<?php if ($isAdmin): ?>
<section class="card">
    <div class="card-header"><h3>Role Permission Matrix (Admin Only)</h3></div>
    <p class="text-muted mb-12">Fine-tune optional capabilities (for example, rate approval delegation). Core security invariants — such as Admin-only privileged account creation and no self-role-elevation — remain strictly enforced in backend code.</p>

    <div class="grid-2">
    <?php foreach ($roles as $role): if ($role['role_name'] === 'admin') continue; ?>
        <form method="post" action="/admin/role-permissions" class="card-inset">
            <?= csrf_field() ?>
            <input type="hidden" name="role_id" value="<?= (int) $role['role_id'] ?>">
            <h4><?= e($role['display_name']) ?> (<code><?= e($role['role_name']) ?></code>)</h4>
            <div class="checkbox-grid mt-8">
                <?php foreach ($permissions as $p):
                    if ($p['permission_key'] === 'users.manage_all' || $p['permission_key'] === 'system.admin') continue;
                    $checked = !empty($rolePermMap[(int) $role['role_id']][(int) $p['permission_id']]);
                ?>
                    <label class="checkbox-label">
                        <input type="checkbox" name="permission_ids[]" value="<?= (int) $p['permission_id'] ?>" <?= $checked ? 'checked' : '' ?>>
                        <span><strong><?= e($p['permission_key']) ?></strong> — <?= e($p['description']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <button type="submit" class="btn btn-outline btn-sm mt-8">Update <?= e($role['display_name']) ?> Permissions</button>
        </form>
    <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
