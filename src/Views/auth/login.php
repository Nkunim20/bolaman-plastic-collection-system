<h2>Welcome Back</h2>
<p class="text-muted mb-16">Sign in with your Bolaman email or username to open your role workspace.</p>

<form method="post" action="/login" class="form-stack">
    <?= csrf_field() ?>
    <div class="form-group">
        <label for="identity">Email or Username</label>
        <input type="text" id="identity" name="identity" required autofocus autocomplete="username" placeholder="e.g. household@bolaman.com">
    </div>
    <div class="form-group">
        <label for="password">Password</label>
        <div class="password-field">
            <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="Enter your password">
            <button type="button" class="password-toggle-btn" data-target="password" aria-label="Show password" aria-pressed="false" title="Show password"></button>
        </div>
    </div>
    <button type="submit" class="btn btn-primary btn-block mt-4">Sign In to Workspace</button>
</form>

<div class="auth-links">
    <span class="text-muted">New household ready to recycle separated plastics?</span>
    <a href="/register" class="btn btn-outline btn-block mt-8">Create a Household Account</a>
</div>

<details class="demo-accounts">
    <summary>Quick-Fill Demo Role Accounts (Password: <code>Bolaman@2026</code>)</summary>
    <p class="field-hint mt-4">Click any role below to auto-fill credentials for testing:</p>
    <div class="demo-chip-grid">
        <button type="button" class="demo-fill-btn" data-email="household@bolaman.com">Household</button>
        <button type="button" class="demo-fill-btn" data-email="collector@bolaman.com">Collector</button>
        <button type="button" class="demo-fill-btn" data-email="aggregator@bolaman.com">Aggregator</button>
        <button type="button" class="demo-fill-btn" data-email="plant@bolaman.com">Recycling Plant</button>
        <button type="button" class="demo-fill-btn" data-email="finance@bolaman.com">Finance Staff</button>
        <button type="button" class="demo-fill-btn" data-email="ops@bolaman.com">Head of Operations</button>
        <button type="button" class="demo-fill-btn" data-email="admin@bolaman.com">System Admin</button>
    </div>
</details>
