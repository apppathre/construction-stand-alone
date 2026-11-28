<?= $this->extend('layouts/portal') ?>

<?= $this->section('content') ?>
<?php
$initials = strtoupper(substr(preg_replace('/\s+/', '', (string) ($user->name ?? 'U')) ?: 'U', 0, 2));
$sessions = $sessions ?? [];
$currentSession = $currentSession ?? '';
$activeSessions = (int) ($activeSessions ?? 0);
?>
<div class="upv-card">
    <div class="upv-id-bar">
        <div class="upv-avatar" aria-hidden="true">
            <?php if (! empty($avatar)): ?>
                <img src="<?= esc($avatar) ?>" alt="">
            <?php else: ?>
                <?= esc($initials) ?>
            <?php endif; ?>
        </div>
        <div class="upv-id-meta">
            <div class="upv-id-name"><?= esc($user->name) ?></div>
            <div class="upv-id-mail"><?= esc($user->email) ?></div>
            <div class="upv-id-tags">
                <span class="upv-tag"><i class="bi bi-person-badge"></i> <?= esc($user->role) ?></span>
                <span class="upv-tag"><i class="bi bi-hdd-network"></i> <?= $activeSessions ?> active session(s)</span>
            </div>
        </div>
    </div>

    <div class="upv-tabs" role="tablist">
        <button type="button" class="upv-tab is-active" data-upv-tab="profile"><i class="bi bi-person"></i> Profile</button>
        <button type="button" class="upv-tab" data-upv-tab="password"><i class="bi bi-key"></i> Password</button>
        <button type="button" class="upv-tab" data-upv-tab="sessions"><i class="bi bi-laptop"></i> Sessions</button>
    </div>

    <div class="upv-panels">
        <section class="upv-panel is-active" data-upv-panel="profile">
            <div class="upv-section-head">
                <strong>Profile information</strong>
                <p>Your name and photo across Construction ERP. Email is your login and cannot be changed here.</p>
            </div>
            <form id="profile-form" class="upv-form upv-form--grid" autocomplete="off">
                <div class="upv-photo-field upv-form__span">
                    <span class="field-label">Profile photo</span>
                    <label class="upv-photo">
                        <span class="upv-photo__preview" id="avatar-preview-wrap">
                            <?php if (! empty($avatar)): ?>
                                <img src="<?= esc($avatar) ?>" alt="" id="avatar-preview">
                            <?php else: ?>
                                <i class="bi bi-person" id="avatar-fallback"></i>
                                <img id="avatar-preview" alt="" style="display:none">
                            <?php endif; ?>
                        </span>
                        <input type="file" name="avatar" accept="image/*" id="avatar-input">
                    </label>
                </div>
                <label>
                    <span class="field-label">Full name *</span>
                    <input type="text" name="name" value="<?= esc($user->name) ?>" required maxlength="120">
                </label>
                <label>
                    <span class="field-label">Email</span>
                    <input type="email" value="<?= esc($user->email) ?>" disabled>
                    <small class="field-hint">Contact an admin if your email must change.</small>
                </label>
                <div class="upv-actions">
                    <button class="btn btn-primary" type="submit" id="profile-save"><i class="bi bi-check2"></i> Save profile</button>
                </div>
            </form>
        </section>

        <section class="upv-panel" data-upv-panel="password" id="change-password">
            <div class="upv-section-head">
                <strong>Change password</strong>
                <p>Other devices will be signed out after a successful change.</p>
            </div>
            <form id="password-form" class="upv-form" autocomplete="off">
                <label>
                    <span class="field-label">Current password</span>
                    <div class="password-wrap">
                        <input type="password" name="current_password" id="current_password" required autocomplete="current-password">
                        <button type="button" class="toggle-pass" data-toggle-password="#current_password" aria-label="Show password"><i class="bi bi-eye"></i></button>
                    </div>
                </label>
                <label>
                    <span class="field-label">New password</span>
                    <div class="password-wrap">
                        <input type="password" name="new_password" id="new_password" required minlength="6" autocomplete="new-password">
                        <button type="button" class="toggle-pass" data-toggle-password="#new_password" aria-label="Show password"><i class="bi bi-eye"></i></button>
                    </div>
                </label>
                <label>
                    <span class="field-label">Confirm new password</span>
                    <div class="password-wrap">
                        <input type="password" name="confirm_password" id="confirm_password" required minlength="6" autocomplete="new-password">
                        <button type="button" class="toggle-pass" data-toggle-password="#confirm_password" aria-label="Show password"><i class="bi bi-eye"></i></button>
                    </div>
                </label>
                <div class="upv-actions">
                    <button class="btn btn-primary" type="submit" id="password-save"><i class="bi bi-key"></i> Update password</button>
                </div>
            </form>
        </section>

        <section class="upv-panel" data-upv-panel="sessions" id="sessions">
            <div class="upv-section-head upv-section-head--row">
                <div>
                    <strong>Login sessions</strong>
                    <p>Devices signed in with your account. End a session to force that device to log in again.</p>
                </div>
                <button type="button" class="btn btn-ghost" id="revoke-others"><i class="bi bi-box-arrow-right"></i> Exit other sessions</button>
            </div>
            <div class="table-wrap">
                <table class="data upv-session-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>When</th>
                            <th>IP</th>
                            <th>Expires</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($sessions === []): ?>
                        <tr><td colspan="6" class="muted">No sessions found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($sessions as $i => $s):
                            $token = (string) ($s->session_token ?? '');
                            $isCurrent = $token !== '' && $token === $currentSession;
                            $isActive = (int) ($s->logged_status ?? 0) === 1;
                            ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td>
                                    <strong><?= esc((string) ($s->created_at ?? '')) ?></strong>
                                    <?php if ($isCurrent): ?><br><span class="upv-current-pill">This device</span><?php endif; ?>
                                </td>
                                <td class="muted"><?= esc((string) ($s->ip_address ?: '—')) ?></td>
                                <td class="muted"><?= esc((string) ($s->session_expiry ?? '—')) ?></td>
                                <td>
                                    <?php if ($isActive): ?>
                                        <span class="upv-status upv-status-active"><i class="bi bi-check-circle-fill"></i> Active</span>
                                    <?php else: ?>
                                        <span class="upv-status upv-status-inactive">Ended</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isActive && ! $isCurrent): ?>
                                        <button type="button" class="btn btn-ghost upv-kill" data-sid="<?= esc($token) ?>" title="End session">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  function showTab(name) {
    document.querySelectorAll('[data-upv-tab]').forEach(function (t) {
      t.classList.toggle('is-active', t.getAttribute('data-upv-tab') === name);
    });
    document.querySelectorAll('[data-upv-panel]').forEach(function (p) {
      p.classList.toggle('is-active', p.getAttribute('data-upv-panel') === name);
    });
  }
  document.querySelectorAll('[data-upv-tab]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var name = btn.getAttribute('data-upv-tab');
      showTab(name);
      var hash = name === 'password' ? '#change-password' : (name === 'sessions' ? '#sessions' : '#profile');
      try { history.replaceState({}, '', hash); } catch (e) {}
    });
  });
  if (location.hash === '#change-password' || location.hash === '#password') showTab('password');
  else if (location.hash === '#sessions') showTab('sessions');

  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.querySelector(btn.getAttribute('data-toggle-password'));
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      var icon = btn.querySelector('i');
      if (icon) icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
  });

  var avatarInput = document.getElementById('avatar-input');
  if (avatarInput) {
    avatarInput.addEventListener('change', function (e) {
      var f = e.target.files[0]; if (!f) return;
      var img = document.getElementById('avatar-preview');
      var fb = document.getElementById('avatar-fallback');
      if (img) { img.src = URL.createObjectURL(f); img.style.display = 'block'; }
      if (fb) fb.style.display = 'none';
    });
  }

  document.getElementById('profile-form').addEventListener('submit', async function (e) {
    e.preventDefault();
    var btn = document.getElementById('profile-save');
    if (btn) btn.disabled = true;
    var fd = new FormData(this);
    var hasFile = !!(avatarInput && avatarInput.files && avatarInput.files.length);
    if (hasFile && window.UploadBar) UploadBar.show('Uploading profile…');
    var res = hasFile
      ? await apiUpload('<?= site_url('profile/save') ?>', fd, {
          onProgress: function (pct, loaded, total) {
            if (!window.UploadBar) return;
            UploadBar.set(pct, total ? Math.round(loaded / 1024) + ' / ' + Math.round(total / 1024) + ' KB' : '');
          }
        })
      : await apiPost('<?= site_url('profile/save') ?>', fd);
    if (window.UploadBar) UploadBar.hide();
    if (btn) btn.disabled = false;
    toast(res.message || (res.ok ? 'Saved' : 'Failed'), !!res.ok);
    if (res.ok) setTimeout(function () { location.reload(); }, 600);
  });

  document.getElementById('password-form').addEventListener('submit', async function (e) {
    e.preventDefault();
    var fd = new FormData(this);
    fd.append('name', <?= json_encode((string) $user->name) ?>);
    var btn = document.getElementById('password-save');
    if (btn) btn.disabled = true;
    var res = await apiPost('<?= site_url('profile/save') ?>', fd);
    if (btn) btn.disabled = false;
    toast(res.message || (res.ok ? 'Saved' : 'Failed'), !!res.ok);
    if (res.ok) setTimeout(function () { location.reload(); }, 600);
  });

  document.querySelectorAll('.upv-kill').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      if (!confirm('End this session? That device will need to sign in again.')) return;
      btn.disabled = true;
      var res = await apiPost('<?= site_url('profile/revokeSession') ?>', { session_token: btn.getAttribute('data-sid') });
      btn.disabled = false;
      toast(res.message || (res.ok ? 'Ended' : 'Failed'), !!res.ok);
      if (res.ok) setTimeout(function () { location.reload(); }, 500);
    });
  });

  var others = document.getElementById('revoke-others');
  if (others) {
    others.addEventListener('click', async function () {
      if (!confirm('Sign out all other devices? This device stays signed in.')) return;
      others.disabled = true;
      var res = await apiPost('<?= site_url('profile/revokeOtherSessions') ?>', {});
      others.disabled = false;
      toast(res.message || (res.ok ? 'Done' : 'Failed'), !!res.ok);
      if (res.ok) setTimeout(function () { location.reload(); }, 500);
    });
  }
})();
</script>
<?= $this->endSection() ?>
