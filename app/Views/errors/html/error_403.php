<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Access denied</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100">
<div class="text-center">
    <h1 class="h3">403 — Access denied</h1>
    <p class="text-muted"><?= esc($message ?? 'You do not have permission for this page.') ?></p>
    <a href="<?= site_url('dashboard') ?>" class="btn btn-primary">Dashboard</a>
</div>
</body>
</html>