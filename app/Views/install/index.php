<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? 'Install') ?> — <?= esc($appName ?? 'Construction ERP') ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background: #f1f5f9; min-height: 100vh; }
        .install-card { max-width: 720px; margin: 3rem auto; border: 1px solid #e2e8f0; border-radius: 16px; }
        .change-log { max-height: 280px; overflow-y: auto; font-size: 0.9rem; }
    </style>
</head>
<body>
<div class="container py-4">
    <div class="card install-card shadow-sm">
        <div class="card-body p-4 p-md-5">
            <h1 class="h3 mb-2"><i class="bi bi-database-gear text-warning"></i> Database install</h1>
            <p class="text-muted">Creates Construction ERP tables and seed data (idempotent).</p>

            <?php if (! empty($error)): ?>
                <div class="alert alert-danger"><?= esc($error) ?></div>
            <?php endif; ?>

            <?php if (! empty($done)): ?>
                <div class="alert alert-success"><?= esc($message ?? 'Install complete.') ?></div>
                <div class="alert alert-info">
                    <strong>Default admin login</strong><br>
                    Email: <code>appathre@gmail.com</code><br>
                    Password: <code>Profit@123</code>
                </div>
                <a class="btn btn-primary" href="<?= site_url('login') ?>">Go to login</a>
            <?php else: ?>
                <form method="post" action="<?= site_url('install/run') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-warning btn-lg">
                        <i class="bi bi-play-fill"></i> Run install
                    </button>
                </form>
                <p class="small text-muted mt-3 mb-0">
                    After install, sign in as <code>appathre@gmail.com</code> / <code>Profit@123</code>
                    (created automatically if no admin exists yet).
                </p>
            <?php endif; ?>

            <?php if (! empty($changes)): ?>
                <h2 class="h6 mt-4">Changes</h2>
                <ul class="change-log list-group list-group-flush border rounded">
                    <?php foreach ($changes as $line): ?>
                        <li class="list-group-item py-1"><?= esc($line) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if (! empty($status)): ?>
                <h2 class="h6 mt-4">Table status</h2>
                <div class="row row-cols-2 row-cols-md-3 g-2 small">
                    <?php foreach ($status as $table => $ok): ?>
                        <div class="col">
                            <span class="badge rounded-pill <?= $ok ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                <?= esc($table) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>