<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'Bolaman Plastic Collection Management System') ?></title>
    <link rel="stylesheet" href="/assets/css/app.css?v=6">
</head>
<body class="auth-body">
    <div class="auth-split">
        <aside class="auth-hero">
            <div>
                <div class="auth-brand-row">
                    <div class="brand-logo" aria-hidden="true">
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 19H4.815a1.83 1.83 0 0 1-1.57-.881 1.785 1.785 0 0 1-.004-1.784L7.196 9.5"/><path d="M11 19h8.2a1.8 1.8 0 0 0 1.55-.89 1.78 1.78 0 0 0 0-1.78L17.2 9.5"/><path d="M14 5.5 12 2 9.8 5.5"/><path d="m14.8 16.5-2.8 2.5 2.8 2.5"/><path d="m6.4 13.5 1.6-3-3.4.3"/></svg>
                    </div>
                    <div>
                        <h1>Bolaman</h1>
                        <div class="hero-sub">Plastic Collection Management System — Ghana</div>
                    </div>
                </div>

                <h2 class="hero-headline">Turning Separated Household Plastics into Traceable Circular Value</h2>

                <ul class="hero-features">
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="20 6 9 17 4 12"/></svg>
                        <span><strong>Households:</strong> Schedule recyclable plastic pickups, follow clear separation guides, and track verified weights.</span>
                    </li>
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="20 6 9 17 4 12"/></svg>
                        <span><strong>Collectors &amp; Aggregators:</strong> Transparent multi-category scale verification and approved GHS purchase rates.</span>
                    </li>
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="20 6 9 17 4 12"/></svg>
                        <span><strong>Finance &amp; Recycling Plants:</strong> Audited collector payouts and batch-to-plant delivery confirmations.</span>
                    </li>
                </ul>
            </div>

            <div class="hero-note">
                <strong>Recyclable Plastics Only:</strong> Bolaman coordinates separated recyclable plastics (PET bottles, HDPE containers, dry LDPE sachets, PP tubs) — never general municipal rubbish.
            </div>
        </aside>

        <main class="auth-panel">
            <?php if (!empty($flashes)): ?>
                <div class="flash-stack">
                    <?php foreach ($flashes as $f): ?>
                        <div class="alert alert-<?= e($f['type']) ?>" role="alert">
                            <span><?= e($f['message']) ?></span>
                            <button type="button" class="alert-close" aria-label="Dismiss">&times;</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?= $content ?>
        </main>
    </div>
    <script src="/assets/js/app.js?v=3"></script>
</body>
</html>
