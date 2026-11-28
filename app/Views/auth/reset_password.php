<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<div class="auth-split">
    <?= view('auth/partials/auth_side', [
        'mode'    => 'reset',
        'appName' => $appName ?? 'Construction ERP',
    ]) ?>
    <section class="auth-split-panel">
        <div class="auth-split-card">
            <div class="login-hero">
                <p class="login-kicker"><i class="bi bi-key-fill"></i> <?= esc($appShort ?? 'Construction') ?></p>
                <h1>Reset password</h1>
                <p class="muted"><?= ! empty($userName) ? 'Hi ' . esc($userName) . '. ' : '' ?>Enter the code from your email, then choose a new password.</p>
            </div>

            <div class="error is-hidden" data-reset-msg hidden role="alert"></div>

            <form method="post" action="<?= site_url('resetPasswordWithToken') ?>" class="login-form" id="resetForm" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="tokenNo" value="<?= esc($tokenno) ?>">
                <input type="hidden" name="userid" value="<?= esc($userid) ?>">
                <label class="field">
                    <span><i class="bi bi-123"></i> Reset code</span>
                    <input type="text" name="otp" id="otp" required maxlength="5" inputmode="numeric" pattern="[0-9]{4}" placeholder="4-digit code" autocomplete="one-time-code">
                </label>
                <label class="field">
                    <span><i class="bi bi-key"></i> New password</span>
                    <div class="password-wrap">
                        <input type="password" name="pass" id="pass" required minlength="6" placeholder="New password" autocomplete="new-password">
                        <button type="button" class="toggle-pass" data-toggle-password="#pass" aria-label="Show password"><i class="bi bi-eye"></i></button>
                    </div>
                </label>
                <label class="field">
                    <span><i class="bi bi-key"></i> Confirm password</span>
                    <div class="password-wrap">
                        <input type="password" name="confirmPass" id="confirmPass" required minlength="6" placeholder="Confirm password" autocomplete="new-password">
                        <button type="button" class="toggle-pass" data-toggle-password="#confirmPass" aria-label="Show password"><i class="bi bi-eye"></i></button>
                    </div>
                </label>
                <button class="btn-login" type="submit" id="resetBtn">
                    <span>Update password</span>
                    <i class="bi bi-arrow-right"></i>
                </button>
            </form>

            <div class="login-footer-bar">
                <a class="link-soft" href="<?= site_url('login') ?>"><i class="bi bi-box-arrow-in-left"></i> Back to login</a>
            </div>
        </div>
    </section>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/auth.js') ?>?v=1"></script>
<script>
(function () {
    var form = document.getElementById('resetForm');
    var err = document.querySelector('[data-reset-msg]');
    var btn = document.getElementById('resetBtn');
    var otp = document.getElementById('otp');
    var pass = document.getElementById('pass');
    var confirmPass = document.getElementById('confirmPass');
    if (!form || !window.AuthUI) return;

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (form.getAttribute('data-busy') === '1') return;

        AuthUI.hideAlert(err);
        AuthUI.markInvalid(otp, false);
        AuthUI.markInvalid(pass, false);
        AuthUI.markInvalid(confirmPass, false);

        var code = (otp.value || '').trim();
        var p1 = pass.value || '';
        var p2 = confirmPass.value || '';
        if (!/^\d{4}$/.test(code)) {
            AuthUI.markInvalid(otp, true);
            AuthUI.showAlert(err, '<i class="bi bi-exclamation-triangle"></i> Enter the 4-digit reset code.');
            otp.focus();
            return;
        }
        if (p1.length < 6) {
            AuthUI.markInvalid(pass, true);
            AuthUI.showAlert(err, '<i class="bi bi-exclamation-triangle"></i> Password must be at least 6 characters.');
            pass.focus();
            return;
        }
        if (p1 !== p2) {
            AuthUI.markInvalid(confirmPass, true);
            AuthUI.showAlert(err, '<i class="bi bi-exclamation-triangle"></i> Password and confirm password do not match.');
            confirmPass.focus();
            return;
        }

        form.setAttribute('data-busy', '1');
        if (btn) { btn.disabled = true; btn.classList.add('is-busy'); }

        AuthUI.postForm(form.action, form).then(function (data) {
            if (data.status === 1) {
                window.location.href = <?= json_encode(site_url('login')) ?>;
                return;
            }
            form.removeAttribute('data-busy');
            if (btn) { btn.disabled = false; btn.classList.remove('is-busy'); }
            AuthUI.showAlert(err, '<i class="bi bi-exclamation-triangle"></i> ' + (data.msg || 'Failed'));
        }).catch(function () {
            form.removeAttribute('data-busy');
            if (btn) { btn.disabled = false; btn.classList.remove('is-busy'); }
            AuthUI.showAlert(err, '<i class="bi bi-exclamation-triangle"></i> Network error. Please try again.');
        });
    });
})();
</script>
<?= $this->endSection() ?>
