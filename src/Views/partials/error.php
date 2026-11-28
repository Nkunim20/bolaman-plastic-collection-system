<div class="card error-card">
    <div class="error-code"><?= (int) ($code ?? 403) ?></div>
    <h2 class="mt-8"><?= e($pageTitle ?? 'Unable to Complete Request') ?></h2>
    <p class="mt-8 text-muted"><?= e($message ?? 'Something prevented this request from completing.') ?></p>
    <div class="info-banner mt-16" style="text-align:left">
        <strong>How to recover:</strong>
        <?php if ((int) ($code ?? 403) === 403): ?>
            Your current role does not have permission for this specific record or action. Return to your role dashboard or sign in with an authorized account.
        <?php elseif ((int) ($code ?? 404) === 404): ?>
            The link or record ID may have moved or does not exist. Use the sidebar menu or return to your dashboard to locate the record.
        <?php else: ?>
            Try going back and retrying your submission. If the issue persists, contact your Bolaman System Administrator.
        <?php endif; ?>
    </div>
    <div class="btn-group mt-16" style="justify-content:center">
        <button type="button" class="btn btn-secondary" onclick="window.history.back()">← Go Back</button>
        <a href="/dashboard" class="btn btn-primary">Return to Dashboard</a>
    </div>
</div>
