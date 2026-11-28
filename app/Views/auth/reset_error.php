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
                <p class="login-kicker"><i class="bi bi-exclamation-triangle"></i> Reset</p>
                <h1><?= esc($title ?? 'Invalid link') ?></h1>
                <p class="muted"><?= esc($message ?? 'This reset link is invalid or expired.') ?></p>
            </div>
            <div class="login-footer-bar">
                <a class="link-soft" href="<?= site_url('forgotPassword') ?>">Request a new reset</a>
                <span class="muted">·</span>
                <a class="link-soft" href="<?= site_url('login') ?>">Back to login</a>
            </div>
        </div>
    </section>
</div>
<?= $this->endSection() ?>
