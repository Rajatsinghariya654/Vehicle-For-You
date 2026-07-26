<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../includes/admin_auth_check.php';
require_once __DIR__ . '/../config/database.php';

$pdo = getDbConnection();

$search = trim($_GET['search'] ?? '');
$sql    = "SELECT u.*,
             (SELECT COUNT(*) FROM rentals r WHERE r.user_id = u.id) as rental_count,
             (SELECT COALESCE(SUM(r2.final_amount),0) FROM rentals r2 WHERE r2.user_id = u.id AND r2.status='confirmed') as total_spent
           FROM users u WHERE 1=1";
$params = [];
if ($search) {
    $sql .= " AND (u.name LIKE :s OR u.email LIKE :s OR u.city LIKE :s)";
    $params['s'] = '%' . $search . '%';
}
$sql .= " ORDER BY u.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Users — Admin · Vehicle For You</title>
<link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="../assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="../assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="../assets/images/apple-touch-icon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
<div class="admin-layout">

  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <div class="admin-main">
    <div class="admin-topbar">
      <div style="display:flex;align-items:center;gap:14px;">
        <button class="admin-topbar__hamburger" id="sidebarToggle"><i class="fa-solid fa-bars"></i></button>
        <h1>Users</h1>
        <a href="export_csv.php?type=users" class="btn btn--ghost btn--sm" style="margin-left:12px;">
          <i class="fa-solid fa-file-csv"></i> Export CSV
        </a>
      </div>
      <div class="admin-topbar__actions">
        <form method="get" style="display:flex;gap:8px;">
          <div class="search-input-wrap">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" name="search" class="search-input" placeholder="Search users…"
              value="<?= htmlspecialchars($search) ?>" autocomplete="off">
          </div>
          <button type="submit" class="btn btn--ghost btn--sm"><i class="fa-solid fa-search"></i></button>
        </form>
      </div>
    </div>

    <div class="admin-content">
      <div class="panel">
        <div class="panel__header">
          <span class="panel__title">Registered Users (<?= count($users) ?>)</span>
          <?php if ($search): ?>
          <a href="users.php" class="btn btn--ghost btn--sm"><i class="fa-solid fa-xmark"></i> Clear</a>
          <?php endif; ?>
        </div>
        <div class="panel__body" style="overflow-x:auto;">
          <table class="admin-table">
            <thead>
              <tr>
                <th>#</th>
                <th>Avatar</th>
                <th>Name</th>
                <th>Email</th>
                <th>Phone</th>
                <th>City</th>
                <th>Bookings</th>
                <th>Total Spent</th>
                <th>Joined</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($users)): ?>
              <tr class="empty-row"><td colspan="9"><i class="fa-solid fa-users"></i> No users registered yet</td></tr>
              <?php else: foreach ($users as $i => $u): ?>
              <tr>
                <td class="text-muted"><?= $i + 1 ?></td>
                <td>
                  <div style="width:36px;height:36px;border-radius:50%;background:rgba(245,158,11,0.15);border:2px solid var(--a-accent);display:flex;align-items:center;justify-content:center;font-weight:800;font-size:15px;color:var(--a-accent);">
                    <?= strtoupper(substr($u['name'], 0, 1)) ?>
                  </div>
                </td>
                <td class="fw-bold"><?= htmlspecialchars($u['name']) ?></td>
                <td class="text-muted"><?= htmlspecialchars($u['email']) ?></td>
                <td class="text-muted"><?= $u['phone'] ? htmlspecialchars($u['phone']) : '<span style="opacity:.4">—</span>' ?></td>
                <td><?= $u['city'] ? htmlspecialchars($u['city']) : '<span class="text-muted">—</span>' ?></td>
                <td>
                  <?php if ($u['rental_count'] > 0): ?>
                  <span style="background:rgba(16,185,129,0.12);color:var(--a-success);padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;">
                    <?= $u['rental_count'] ?> booking<?= $u['rental_count']>1?'s':'' ?>
                  </span>
                  <?php else: ?>
                  <span class="text-muted" style="font-size:13px;">No bookings</span>
                  <?php endif; ?>
                </td>
                <td class="fw-bold <?= $u['total_spent'] > 0 ? 'text-success' : 'text-muted' ?>">
                  <?= $u['total_spent'] > 0 ? '₹'.number_format($u['total_spent'], 0) : '—' ?>
                </td>
                <td class="text-muted" style="font-size:13px;">
                  <?= date('d M Y', strtotime($u['created_at'])) ?>
                </td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
document.getElementById('sidebarToggle')?.addEventListener('click', () => {
  document.getElementById('adminSidebar').classList.toggle('is-open');
});
</script>
</body>
</html>
