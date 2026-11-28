<?php
$mode    = $mode ?? 'signin';
$appName = $appName ?? 'Construction ERP';
$modules = [
    ['icon' => 'bi-building',       'label' => 'Projects',     'summary' => 'Sites & status'],
    ['icon' => 'bi-box-seam',       'label' => 'Inventory',    'summary' => 'Hub & site stores'],
    ['icon' => 'bi-cart-check',     'label' => 'Purchase',     'summary' => 'PO · GRN · returns'],
    ['icon' => 'bi-arrow-left-right','label'=> 'Transfers',    'summary' => 'Central to site'],
    ['icon' => 'bi-hammer',         'label' => 'Site issue',   'summary' => 'Material to work'],
    ['icon' => 'bi-people',         'label' => 'Contract labor','summary'=> 'Wages & RA bills'],
    ['icon' => 'bi-camera',         'label' => 'Challan capture','summary'=> 'Photo / PDF docs'],
    ['icon' => 'bi-shield-check',   'label' => 'Approvals',    'summary' => 'Draft → post'],
];
?>
<aside class="auth-split-visual" aria-hidden="true">
    <div class="auth-split-photo"></div>
    <div class="auth-split-glow"></div>
    <div class="auth-split-copy auth-split-copy--modules">
        <div class="auth-split-brand">
            <strong><?= esc($appName) ?></strong>
            <span>Build</span>
        </div>
        <p class="auth-split-kicker"><i class="bi bi-hard-hat"></i> Project · Store · Labor</p>

        <?php if ($mode === 'signin'): ?>
            <h2>Site control<br>on one desk.</h2>
            <p class="auth-split-lead">Projects, multi-location stock, purchase &amp; GRN with challan photos, transfers, and contract wages — built for construction teams.</p>
            <div class="auth-module-grid auth-side-dense">
                <?php foreach ($modules as $i => $m): ?>
                    <div class="auth-module-card">
                        <span class="auth-module-ico <?= $i % 2 === 0 ? 'is-gold' : 'is-navy' ?>">
                            <i class="bi <?= esc($m['icon']) ?>"></i>
                        </span>
                        <div>
                            <strong><?= esc($m['label']) ?></strong>
                            <small><?= esc($m['summary']) ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="auth-key-row auth-side-dense">
                <div class="auth-key"><i class="bi bi-shield-check"></i><span>Secure</span></div>
                <div class="auth-key"><i class="bi bi-phone"></i><span>Touch</span></div>
                <div class="auth-key"><i class="bi bi-layers"></i><span>Glass UI</span></div>
                <div class="auth-key"><i class="bi bi-geo-alt"></i><span>Sites</span></div>
            </div>
        <?php elseif ($mode === 'forgot'): ?>
            <h2>Reset your<br>password.</h2>
            <p class="auth-split-lead">We create a short-lived code so you can set a new password and get back to site ops.</p>
            <div class="auth-module-grid auth-module-grid--compact auth-side-dense">
                <div class="auth-module-card">
                    <span class="auth-module-ico is-gold"><i class="bi bi-shield-lock"></i></span>
                    <div><strong>Secure reset</strong><small>Code expires in 10 minutes</small></div>
                </div>
                <div class="auth-module-card">
                    <span class="auth-module-ico is-navy"><i class="bi bi-envelope-check"></i></span>
                    <div><strong>Email link</strong><small>Open the link, enter the code</small></div>
                </div>
            </div>
        <?php else: ?>
            <h2>Set a new<br>password.</h2>
            <p class="auth-split-lead">Choose a strong password, then sign in to Construction ERP.</p>
        <?php endif; ?>
    </div>
</aside>
