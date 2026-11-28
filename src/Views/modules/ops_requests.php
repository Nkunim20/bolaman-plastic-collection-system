<section class="card mb-16">
    <div class="card-header">
        <h3>Filter Collection Requests</h3>
        <form method="get" action="/ops/requests" class="inline-form">
            <select name="status">
                <option value="">All Statuses</option>
                <?php foreach (['pending','assigned','accepted','scheduled','on_the_way','collected','delivered','cancelled'] as $st): ?>
                    <option value="<?= $st ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $st)) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
        </form>
    </div>

    <div class="info-banner mb-12">
        <strong>Automatic Available-Collector Assignment Active:</strong> New household requests are automatically matched to the best <strong>Available</strong> collector by area and workload (<?= count($collectors) ?> available<?php if (!empty($unavailableCount)): ?>, <?= (int) $unavailableCount ?> busy/unavailable excluded<?php endif; ?>). Collectors can <strong>Accept</strong> or <strong>Decline</strong>; declined requests auto-reassign to the next available collector or return to <strong>Pending</strong> if none remain. You can still manually reassign any request below.
    </div>

    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Request Ref</th><th>Household &amp; Area</th><th>Preferred / Scheduled</th><th>Collector</th><th>Status</th><th>Assign Available Collector / Reschedule</th></tr></thead>
            <tbody>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td><a href="/requests/<?= (int) $r['request_id'] ?>"><strong><?= e($r['request_reference']) ?></strong></a><br><small><?= e($r['collection_reference'] ?: '') ?></small></td>
                    <td>
                        <strong><?= e($r['household_name']) ?></strong><br>
                        <small><?= e($r['collection_address']) ?> (<?= e($r['area']) ?>)</small>
                        <?php if (!empty($r['last_decline_summary']) && $r['request_status'] === 'pending'): ?>
                            <div class="mt-4"><span class="badge badge-warning">Previously Declined</span> <small class="text-warning"><?= e($r['last_decline_summary']) ?></small></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        Pref: <?= format_date($r['preferred_date']) ?> (<?= e($r['preferred_time_window']) ?>)
                        <?php if ($r['scheduled_date']): ?><br><strong>Sched: <?= format_date($r['scheduled_date']) ?> (<?= e($r['scheduled_time_window']) ?>)</strong><?php endif; ?>
                    </td>
                    <td><?= $r['collector_name'] ? e($r['collector_name']) . '<br>' . status_badge($r['collector_availability']) : '<span class="text-muted">Unassigned</span>' ?></td>
                    <td><?= status_badge($r['request_status']) ?></td>
                    <td>
                        <?php if (!in_array($r['request_status'], ['collected','delivered','cancelled'], true)): ?>
                            <?php if (empty($collectors)): ?>
                                <span class="text-warning text-sm">No available collectors right now.</span>
                            <?php else: ?>
                                <form method="post" action="/ops/requests/<?= (int) $r['request_id'] ?>/assign" class="inline-form">
                                    <?= csrf_field() ?>
                                    <select name="collector_id" required>
                                        <option value="">— Available Collector —</option>
                                        <?php foreach ($collectors as $c): ?>
                                            <option value="<?= (int) $c['collector_id'] ?>" <?= (int) $r['assigned_collector_id'] === (int) $c['collector_id'] ? 'selected' : '' ?>>
                                                <?= e($c['full_name']) ?> (<?= e($c['assigned_area'] ?: 'General') ?> · Available)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="date" name="scheduled_date" value="<?= e($r['scheduled_date'] ?: $r['preferred_date']) ?>">
                                    <input type="text" name="scheduled_time_window" value="<?= e($r['scheduled_time_window'] ?: $r['preferred_time_window']) ?>" style="width:120px">
                                    <button type="submit" class="btn btn-primary btn-sm">Assign</button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-muted text-sm">Completed / Closed</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
