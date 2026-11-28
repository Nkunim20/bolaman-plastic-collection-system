<h2>Household Self-Registration</h2>
<p class="text-muted mb-12">Create your free household account to schedule recyclable plastic collections. <strong>No collection fees apply.</strong></p>

<form method="post" action="/register" class="form-grid mt-8">
    <?= csrf_field() ?>
    <div class="form-group">
        <label for="full_name">Full / Household Name *</label>
        <input type="text" id="full_name" name="full_name" required autocomplete="name" placeholder="e.g. Efua Boateng">
    </div>
    <div class="form-group">
        <label for="phone">Contact Phone *</label>
        <input type="tel" id="phone" name="phone" required autocomplete="tel" placeholder="+233 24 000 0000">
    </div>
    <div class="form-group">
        <label for="email">Email Address *</label>
        <input type="email" id="email" name="email" required autocomplete="email" placeholder="you@example.com">
    </div>
    <div class="form-group">
        <label for="username">Username *</label>
        <input type="text" id="username" name="username" required minlength="3" autocomplete="username" placeholder="e.g. efua_legon">
    </div>
    <div class="form-group full-span">
        <label for="address">Street Address / House Number *</label>
        <input type="text" id="address" name="address" required placeholder="House No. 18 Palm Avenue, East Legon">
    </div>
    <div class="form-group">
        <label for="area">Area / Neighbourhood *</label>
        <input type="text" id="area" name="area" required placeholder="e.g. East Legon, Accra">
    </div>
    <div class="form-group">
        <label for="additional_location_details">Gate / Landmark Details</label>
        <input type="text" id="additional_location_details" name="additional_location_details" placeholder="e.g. White gate near pharmacy">
    </div>

    <div class="form-group">
        <label for="password">Password *</label>
        <div class="password-field">
            <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password" data-pw-strength placeholder="At least 8 characters">
            <button type="button" class="password-toggle-btn" data-target="password" aria-label="Show password" aria-pressed="false" title="Show password"></button>
        </div>
        <div class="pw-strength-wrap">
            <div class="pw-strength-bar"><div class="pw-strength-fill" id="pwStrengthFill"></div></div>
            <div class="field-hint" id="pwStrengthLabel">Enter a password</div>
            <div class="pw-checklist">
                <span id="pwChkLen">• 8+ chars</span>
                <span id="pwChkCase">• Upper &amp; lower</span>
                <span id="pwChkNum">• Number</span>
            </div>
        </div>
    </div>

    <div class="form-group">
        <label for="password_confirm">Confirm Password *</label>
        <div class="password-field">
            <input type="password" id="password_confirm" name="password_confirm" required minlength="8" autocomplete="new-password" placeholder="Re-enter password">
            <button type="button" class="password-toggle-btn" data-target="password_confirm" aria-label="Show confirm password" aria-pressed="false" title="Show password"></button>
        </div>
        <div class="field-hint" id="pwMatchMsg">Must match your password</div>
    </div>

    <div class="form-group full-span mt-4">
        <button type="submit" class="btn btn-primary btn-block">Create Household Account</button>
    </div>
</form>

<div class="auth-links">
    <span class="text-muted">Already registered?</span> <a href="/login"><strong>Sign In</strong></a>
</div>
