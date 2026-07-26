<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../includes/admin_auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/Csrf.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') Csrf::verify();

function formatDuration($days, $hours, $minutes) {
    $parts = [];
    if ($days > 0) {
        $parts[] = $days . ' day' . ($days > 1 ? 's' : '');
    }
    if ($hours > 0) {
        $parts[] = $hours . ' hr' . ($hours > 1 ? 's' : '');
    }
    if ($minutes > 0) {
        $parts[] = $minutes . ' min' . ($minutes > 1 ? 's' : '');
    }
    return empty($parts) ? '0 mins' : implode(', ', $parts);
}

$pdo = getDbConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_notifications_read') {
    $pdo->exec("UPDATE admin_notifications SET is_read = 1 WHERE is_read = 0");
    header('Location: index.php');
    exit;
}

// KPI stats
// 'revenue' only counts rentals whose payment has been confirmed by the admin —
// a COD booking is worth ₹0 here until cash is marked deposited, and a UPI
// booking is worth ₹0 until its transaction ID is verified. This keeps the
// dashboard number honest (money actually in hand), separate from 'pending'
// (money promised but not yet confirmed).
$stats = [
    'vehicles' => $pdo->query("SELECT COUNT(*) FROM vehicles")->fetchColumn(),
    'available'=> $pdo->query("SELECT COUNT(*) FROM vehicles WHERE is_available=1")->fetchColumn(),
    'users'    => $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'rentals'  => $pdo->query("SELECT COUNT(*) FROM rentals")->fetchColumn(),
    'revenue'  => $pdo->query(
        "SELECT COALESCE(SUM(final_amount),0) FROM rentals WHERE status IN ('confirmed','completed') AND payment_status='paid'"
    )->fetchColumn(),
    'pending_revenue' => $pdo->query(
        "SELECT COALESCE(SUM(final_amount),0) FROM rentals WHERE status IN ('confirmed','completed') AND payment_status!='paid'"
    )->fetchColumn(),
    'service_fund' => $pdo->query(
        "SELECT COALESCE(SUM(final_amount),0) FROM rentals WHERE status IN ('confirmed','completed') AND payment_status='paid' AND payment_method='UPI'"
    )->fetchColumn(),
];

// Recent rentals
$recent = $pdo->query(
    "SELECT r.*, u.name as uname, v.brand, v.model
     FROM rentals r
     JOIN users u ON u.id = r.user_id
     JOIN vehicles v ON v.id = r.vehicle_id
     ORDER BY r.booked_at DESC LIMIT 8"
)->fetchAll();

$notifications = $pdo->query(
  "SELECT *
   FROM admin_notifications
   ORDER BY created_at DESC
   LIMIT 6"
)->fetchAll();

$adminName = $_SESSION['admin_user'] ?? 'Admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard — Admin · Vehicle For You</title>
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
    <!-- Topbar -->
    <div class="admin-topbar">
      <div style="display:flex;align-items:center;gap:14px;">
        <button class="admin-topbar__hamburger" id="sidebarToggle">
          <i class="fa-solid fa-bars"></i>
        </button>
        <h1>Dashboard</h1>
      </div>
    </div>

    <div class="admin-content">

      <!-- Stats -->
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--amber">
            <i class="fa-solid fa-car-side"></i>
          </div>
          <div>
            <div class="stat-card__val"><?= $stats['vehicles'] ?></div>
            <div class="stat-card__label">Total Vehicles</div>
            <div style="font-size:12px;color:var(--a-success);margin-top:4px;">
              <i class="fa-solid fa-circle-check"></i> <?= $stats['available'] ?> available
            </div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--indigo">
            <i class="fa-solid fa-users"></i>
          </div>
          <div>
            <div class="stat-card__val"><?= $stats['users'] ?></div>
            <div class="stat-card__label">Registered Users</div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--green">
            <i class="fa-solid fa-calendar-check"></i>
          </div>
          <div>
            <div class="stat-card__val"><?= $stats['rentals'] ?></div>
            <div class="stat-card__label">Total Bookings</div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--orange">
            <i class="fa-solid fa-indian-rupee-sign"></i>
          </div>
          <div>
            <div class="stat-card__val">₹<?= number_format($stats['revenue'], 0) ?></div>
            <div class="stat-card__label">Total Revenue (confirmed)</div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--amber">
            <i class="fa-solid fa-clock"></i>
          </div>
          <div>
            <div class="stat-card__val">₹<?= number_format($stats['pending_revenue'], 0) ?></div>
            <div class="stat-card__label">Pending (unconfirmed COD/UPI)</div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--indigo">
            <i class="fa-solid fa-screwdriver-wrench"></i>
          </div>
          <div>
            <div class="stat-card__val">₹<?= number_format($stats['service_fund'], 0) ?></div>
            <div class="stat-card__label">Verified UPI Fund (service/repair)</div>
          </div>
        </div>
      </div>

      <!-- Recent Rentals -->
      <div class="panel">
        <div class="panel__header">
          <span class="panel__title">Recent Bookings</span>
          <a href="rentals.php" class="btn btn--ghost btn--sm">View All</a>
        </div>
        <div class="panel__body">
          <table class="admin-table">
            <thead>
              <tr>
                <th>#</th>
                <th>Customer</th>
                <th>Vehicle</th>
                <th>Duration</th>
                <th>Final Amount</th>
                <th>Status</th>
                <th>Date</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($recent)): ?>
              <tr class="empty-row"><td colspan="7"><i class="fa-solid fa-inbox"></i> No bookings yet</td></tr>
              <?php else: foreach ($recent as $r): ?>
              <tr>
                <td class="text-muted fw-bold">#<?= $r['id'] ?></td>
                <td><?= htmlspecialchars($r['uname']) ?></td>
                <td><?= htmlspecialchars($r['brand'].' '.$r['model']) ?></td>
                <td><?= formatDuration($r['days'], $r['hours'], $r['minutes']) ?></td>
                <td class="fw-bold">₹<?= number_format($r['final_amount'], 0) ?></td>
                <td><span class="status-badge status-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
                <td class="text-muted" style="font-size:13px;"><?= date('d M Y, h:i A', strtotime($r['booked_at'])) ?></td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="panel">
        <div class="panel__header">
          <span class="panel__title">Notification Feed</span>
          <form method="post" style="margin:0;"><?= Csrf::field() ?>
            <input type="hidden" name="action" value="mark_notifications_read">
            <button type="submit" class="btn btn--ghost btn--sm"><i class="fa-solid fa-check-double"></i> Mark all read</button>
          </form>
        </div>
        <div class="panel__body" style="padding:18px 22px;display:grid;gap:12px;">
          <?php if (empty($notifications)): ?>
            <div class="empty-row" style="padding:10px 0;">No notifications yet</div>
          <?php else: foreach ($notifications as $notification):
              $iconMap = [
                'return'            => 'fa-right-left',
                'payment'           => 'fa-mobile-screen-button',
                'payment_confirmed' => 'fa-circle-check',
                'booking'           => 'fa-calendar-check',
              ];
              $icon = $iconMap[$notification['type']] ?? 'fa-bell';
          ?>
            <div style="display:flex;gap:12px;align-items:flex-start;padding:14px 16px;border:1px solid var(--a-border);border-radius:12px;background:<?= $notification['is_read'] ? 'rgba(255,255,255,0.02)' : 'rgba(245,158,11,0.05)' ?>;position:relative;">
              <?php if (!$notification['is_read']): ?>
                <span style="position:absolute;top:12px;right:14px;width:8px;height:8px;border-radius:50%;background:var(--a-accent);"></span>
              <?php endif; ?>
              <div style="width:36px;height:36px;border-radius:10px;background:rgba(245,158,11,0.14);color:var(--a-accent);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <i class="fa-solid <?= $icon ?>"></i>
              </div>
              <div>
                <div style="font-weight:700;margin-bottom:3px;"><?= htmlspecialchars($notification['title']) ?></div>
                <div style="color:var(--a-muted);font-size:13px;line-height:1.5;"><?= htmlspecialchars($notification['message']) ?></div>
                <div style="margin-top:4px;color:var(--a-muted);font-size:11px;"><?= date('d M Y, h:i A', strtotime($notification['created_at'])) ?></div>
              </div>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>

    </div>
  </div>
</div>

<script src="../assets/js/admin.js"></script>
</body>
</html>
