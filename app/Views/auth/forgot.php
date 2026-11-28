<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<div class="auth-split">
    <?= view('auth/partials/auth_side', [
        'mode'    => 'forgot',
        'appName' => $appName ?? 'Construction ERP',
    ]) ?>
    <section class="auth-split-panel">
        <div class="auth-split-card">
            <div class="login-hero">
                <p class="login-kicker"><i class="bi bi-key"></i> <?= esc($appShort ?? 'Construction') ?></p>
                <h1>Forgot password</h1>
                <p class="muted">Enter your registered email. We will create a reset code.</p>
            </div>

            <div class="error is-hidden" data-forgot-msg hidden role="alert"></div>
            <div class="flash is-hidden" data-forgot-ok hidden role="status"></div>
            <div class="info-dev is-hidden" data-forgot-dev hidden></div>

            <form method="post" action="<?= site_url('forgotPasswordAjax') ?>" class="login-form" id="forgotForm" novalidate>
                <?= csrf_field() ?>
                <label class="field">
                    <span><i class="bi bi-envelope"></i> Email</span>
                    <input type="email" name="email" id="email" required autofocus placeholder="you@company.com" autocomplete="email">
                </label>
                <button class="btn-login" type="submit" id="forgotBtn">
                    <span>Send reset code</span>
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
    var form = document.getElementById('forgotForm');
    var err = document.querySelector('[data-forgot-msg]');
    var ok = document.querySelector('[data-forgot-ok]');
    var dev = document.querySelector('[data-forgot-dev]');
    var btn = document.getElementById('forgotBtn');
    var email = document.getElementById('email');
    if (!form || !window.AuthUI) return;

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (form.getAttribute('data-busy') === '1') return;

        AuthUI.hideAlert(err);
        AuthUI.hideAlert(ok);
        AuthUI.hideAlert(dev);
        AuthUI.markInvalid(email, false);

        var emailVal = (email.value || '').trim();
        if (!emailVal) {
            AuthUI.markInvalid(email, true);
            AuthUI.showAlert(err, '<i class="bi bi-exclamation-triangle"></i> Email is required.');
            email.focus();
            return;
        }
        if (!AuthUI.isEmail(emailVal)) {
            AuthUI.markInvalid(email, true);
            AuthUI.showAlert(err, '<i class="bi bi-exclamation-triangle"></i> Enter a valid email address.');
            email.focus();
            return;
        }

        form.setAttribute('data-busy', '1');
        if (btn) { btn.disabled = true; btn.classList.add('is-busy'); }

        AuthUI.postForm(form.action, form).then(function (data) {
            form.removeAttribute('data-busy');
            if (btn) { btn.disabled = false; btn.classList.remove('is-busy'); }
            if (data.status === 1) {
                AuthUI.showAlert(ok, '<i class="bi bi-check-circle"></i> ' + (data.msg || 'Reset code created.'));
                if (data.reset_url && dev) {
                    AuthUI.showAlert(
                        dev,
                        '<strong>Open this reset link</strong> (local / no mail server):<br><a href="' + data.reset_url + '">' + data.reset_url + '</a>'
                        + (data.dev_otp ? '<br>Code: <strong>' + data.dev_otp + '</strong>' : '')
                    );
                }
                return;
            }
            AuthUI.markInvalid(email, true);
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
