<section class="card">
    <div class="card-header">
        <h3>Your Notifications</h3>
        <form method="post" action="/notifications/read-all">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline btn-sm">Mark All as Read</button>
        </form>
    </div>

    <?php if (empty($notifications)): ?>
        <div class="empty-state">You have no notifications.</div>
    <?php else: ?>
        <ul class="notif-list">
            <?php foreach ($notifications as $n): ?>
                <li class="<?= $n['is_read'] ? '' : 'unread' ?>">
                    <div class="notif-row">
                        <div>
                            <strong><?= e($n['title']) ?></strong>
                            <p><?= e($n['message']) ?></p>
                            <small><?= format_datetime($n['created_at']) ?></small>
                        </div>
                        <?php if (!$n['is_read']): ?>
                            <form method="post" action="/notifications/<?= (int) $n['notification_id'] ?>/read">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-secondary btn-sm">Mark Read</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
