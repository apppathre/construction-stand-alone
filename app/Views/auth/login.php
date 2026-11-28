<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<div class="auth-split">
    <?= view('auth/partials/auth_side', [
        'mode'    => 'signin',
        'appName' => $appName ?? 'Construction ERP',
    ]) ?>
    <section class="auth-split-panel">
        <div class="auth-split-card">
            <div class="login-hero">
                <p class="login-kicker"><i class="bi bi-shield-lock-fill"></i> <?= esc($appShort ?? 'Construction') ?></p>
                <h1>Sign in</h1>
                <p class="muted">Enter your email and password to continue.</p>
            </div>

            <?php if (session()->getFlashdata('status')): ?>
                <div class="flash"><i class="bi bi-check-circle"></i> <?= esc(session()->getFlashdata('status')) ?></div>
            <?php endif; ?>
            <?php if (session()->getFlashdata('error')): ?>
                <div class="error" role="alert"><i class="bi bi-exclamation-triangle"></i> <?= esc(session()->getFlashdata('error')) ?></div>
            <?php endif; ?>

            <div class="error is-hidden" data-login-error hidden role="alert"></div>

            <form method="post" action="<?= site_url('loginme') ?>" class="login-form" id="loginForm" autocomplete="on" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="redirect" id="loginRedirect" value="<?= esc($redirect ?? '') ?>">
                <label class="field">
                    <span><i class="bi bi-envelope"></i> Email</span>
                    <input type="email" name="userid" id="login-email" required autofocus placeholder="you@company.com" autocomplete="username">
                </label>
                <label class="field">
                    <span><i class="bi bi-key"></i> Password</span>
                    <div class="password-wrap">
                        <input type="password" name="password" id="login-password" required placeholder="Your password" autocomplete="current-password">
                        <button type="button" class="toggle-pass" data-toggle-password="#login-password" aria-label="Show password">
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                </label>
                <div class="login-meta">
                    <label class="checkbox">
                        <input type="checkbox" name="remember" value="1" checked>
                        <span>Remember me</span>
                    </label>
                    <a class="link-soft" href="<?= site_url('forgotPassword') ?>">Forgot password?</a>
                </div>
                <button class="btn-login" type="submit" id="loginBtn">
                    <span>Login</span>
                    <i class="bi bi-arrow-right"></i>
                </button>
            </form>
        </div>
    </section>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/auth.js') ?>?v=1"></script>
<script>
(function () {
    var form = document.getElementById('loginForm');
    var errBox = document.querySelector('[data-login-error]');
    var btn = document.getElementById('loginBtn');
    var email = document.getElementById('login-email');
    var pass = document.getElementById('login-password');
    if (!form || !window.AuthUI) return;

    var qsRedirect = new URLSearchParams(window.location.search).get('redirect') || '';
    var redirectInput = document.getElementById('loginRedirect');
    if (qsRedirect && redirectInput) {
        redirectInput.value = qsRedirect.replace(/^\/+/, '').split('/')[0];
    }

    function clearMarks() {
        AuthUI.markInvalid(email, false);
        AuthUI.markInvalid(pass, false);
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (form.getAttribute('data-busy') === '1') return;

        clearMarks();
        AuthUI.hideAlert(errBox);

        var emailVal = (email.value || '').trim();
        var passVal = pass.value || '';
        if (!emailVal) {
            AuthUI.markInvalid(email, true);
            AuthUI.showAlert(errBox, '<i class="bi bi-exclamation-triangle"></i> Email is required.');
            email.focus();
            return;
        }
        if (!AuthUI.isEmail(emailVal)) {
            AuthUI.markInvalid(email, true);
            AuthUI.showAlert(errBox, '<i class="bi bi-exclamation-triangle"></i> Enter a valid email address.');
            email.focus();
            return;
        }
        if (!passVal) {
            AuthUI.markInvalid(pass, true);
            AuthUI.showAlert(errBox, '<i class="bi bi-exclamation-triangle"></i> Password is required.');
            pass.focus();
            return;
        }

        form.setAttribute('data-busy', '1');
        if (btn) { btn.disabled = true; btn.classList.add('is-busy'); }

        AuthUI.postForm(form.action, form).then(function (data) {
            if (data.status === 1) {
                var land = (qsRedirect || (redirectInput && redirectInput.value) || data.redirect || 'dashboard')
                    .toString().replace(/^\/+/, '').split('/')[0] || 'dashboard';
                window.location.href = <?= json_encode(rtrim(site_url('/'), '/')) ?> + '/' + land;
                return;
            }
            form.removeAttribute('data-busy');
            if (btn) { btn.disabled = false; btn.classList.remove('is-busy'); }
            AuthUI.markInvalid(email, true);
            AuthUI.markInvalid(pass, true);
            AuthUI.showAlert(errBox, '<i class="bi bi-exclamation-triangle"></i> ' + (data.msg || 'Login failed'));
        }).catch(function () {
            form.removeAttribute('data-busy');
            if (btn) { btn.disabled = false; btn.classList.remove('is-busy'); }
            AuthUI.showAlert(errBox, '<i class="bi bi-exclamation-triangle"></i> Network error. Please try again.');
        });
    });
})();
</script>
<?= $this->endSection() ?>
