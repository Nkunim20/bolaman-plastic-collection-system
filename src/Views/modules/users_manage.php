<section class="card mb-16">
    <div class="card-header">
        <h3>Create New Account</h3>
        <span class="badge badge-info">Allowed Roles: <?= e(implode(', ', $creatableRoles)) ?></span>
    </div>
    <p class="text-muted mb-12">
        <?php if ($isAdmin): ?>
            As <strong>System Administrator</strong>, you may create Admin, Head of Operations, and operational accounts.
        <?php else: ?>
            As <strong>Head of Operations</strong>, you may create Collector, Aggregator, Recycling Plant, and Finance Staff accounts. Creating Admin or Head of Operations accounts is restricted to existing Administrators.
        <?php endif; ?>
    </p>

    <form method="post" action="/users" id="createUserForm" class="form-grid-3">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="u_role_name">Account Role *</label>
            <select id="u_role_name" name="role_name" required>
                <?php foreach ($allRoles as $r): if (!in_array($r['role_name'], $creatableRoles, true)) continue; ?>
                    <option value="<?= e($r['role_name']) ?>"><?= e($r['display_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group"><label>Full Name *</label><input type="text" name="full_name" required></div>
        <div class="form-group"><label>Phone Number *</label><input type="text" name="phone" required placeholder="+233 ..."></div>
        <div class="form-group"><label>Email Address *</label><input type="email" name="email" required></div>
        <div class="form-group"><label>Username *</label><input type="text" name="username" required minlength="3"></div>
        <div class="form-group">
            <label for="u_temp_pw">Temporary Password (min 8 chars) *</label>
            <div class="password-field">
                <input type="password" id="u_temp_pw" name="password" required minlength="8" autocomplete="new-password" placeholder="Set initial password">
                <button type="button" class="password-toggle-btn" data-target="u_temp_pw" aria-label="Show password" aria-pressed="false" title="Show password"></button>
            </div>
        </div>

        <!-- Role-specific conditional fields toggled via JS -->
        <div class="form-group role-field role-collector">
            <label>Collector Assigned Area</label>
            <input type="text" name="assigned_area" placeholder="e.g. Dansoman & Kaneshie">
        </div>
        <div class="form-group role-field role-collector">
            <label>Default Aggregation Point</label>
            <select name="default_aggregation_point_id">
                <option value="">— Optional —</option>
                <?php foreach ($points as $pt): ?>
                    <option value="<?= (int) $pt['aggregation_point_id'] ?>"><?= e($pt['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group role-field role-collector">
            <label>Collector Engagement Type</label>
            <select name="collector_type">
                <option value="unspecified">Unspecified (Configurable)</option>
                <option value="employee">Bolaman Employee</option>
                <option value="independent">Independent Collector</option>
            </select>
        </div>

        <div class="form-group role-field role-aggregator">
            <label>Initial Assigned Aggregation Point</label>
            <select name="aggregation_point_id">
                <option value="">— Select Hub —</option>
                <?php foreach ($points as $pt): ?>
                    <option value="<?= (int) $pt['aggregation_point_id'] ?>"><?= e($pt['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group role-field role-recycling_plant">
            <label>Recycling Plant Organization Name</label>
            <input type="text" name="plant_name" placeholder="e.g. Accra PolyCycle Ltd.">
        </div>
        <div class="form-group role-field role-recycling_plant">
            <label>Plant Street Address</label>
            <input type="text" name="plant_address" placeholder="Industrial Area, Accra">
        </div>

        <div class="form-group role-field role-household">
            <label>Household Address</label>
            <input type="text" name="address" placeholder="House No. / Street">
        </div>
        <div class="form-group role-field role-household">
            <label>Household Area</label>
            <input type="text" name="area" placeholder="Neighbourhood">
        </div>

        <div class="form-group full-span">
            <button type="submit" class="btn btn-primary btn-sm">Create Account</button>
        </div>
    </form>
</section>

<section class="card">
    <div class="card-header">
        <h3>System User Directory (<?= count($users) ?>)</h3>
        <form method="get" action="/users" class="inline-form">
            <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search name/email">
            <select name="role">
                <option value="">All Roles</option>
                <?php foreach ($allRoles as $r): ?>
                    <option value="<?= e($r['role_name']) ?>" <?= $roleFilter === $r['role_name'] ? 'selected' : '' ?>><?= e($r['display_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-compact">
            <thead><tr><th>User</th><th>Role</th><th>Status</th><th>Last Login</th><th>Manage Status (Preserves History)</th><?php if ($isAdmin): ?><th>Role Assignment</th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($users as $u):
                $isSelf = (int) $u['user_id'] === (int) $currentUser['user_id'];
                $canManageStatus = !$isSelf && ($isAdmin || !in_array($u['role_name'], ['admin','head_of_operations'], true));
            ?>
                <tr>
                    <td><strong><?= e($u['full_name']) ?></strong><br><small><?= e($u['email']) ?> (<?= e($u['username']) ?>) | <?= e($u['phone']) ?></small></td>
                    <td><?= e($u['role_display_name']) ?></td>
                    <td><?= status_badge($u['account_status']) ?></td>
                    <td><?= format_datetime($u['last_login_at']) ?></td>
                    <td>
                        <?php if ($canManageStatus): ?>
                            <form method="post" action="/users/<?= (int) $u['user_id'] ?>/status" class="inline-form" data-confirm="Change account status for <?= e($u['full_name']) ?>? Historical records will be preserved.">
                                <?= csrf_field() ?>
                                <select name="account_status">
                                    <?php foreach (['active','suspended','deactivated'] as $st): ?>
                                        <option value="<?= $st ?>" <?= $u['account_status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-secondary btn-sm">Update</button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted text-sm"><?= $isSelf ? 'Current Session' : 'Admin Only' ?></span>
                        <?php endif; ?>
                    </td>
                    <?php if ($isAdmin): ?>
                    <td>
                        <?php if (!$isSelf): ?>
                            <form method="post" action="/users/<?= (int) $u['user_id'] ?>/role" class="inline-form" data-confirm="Reassign role for <?= e($u['full_name']) ?>?">
                                <?= csrf_field() ?>
                                <select name="role_name">
                                    <?php foreach ($allRoles as $r): ?>
                                        <option value="<?= e($r['role_name']) ?>" <?= $u['role_name'] === $r['role_name'] ? 'selected' : '' ?>><?= e($r['display_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-outline btn-sm">Save</button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted text-sm">Self-locked</span>
                        <?php endif; ?>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
