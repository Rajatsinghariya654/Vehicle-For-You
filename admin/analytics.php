<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../includes/admin_auth_check.php';
require_once __DIR__ . '/../config/database.php';

$pdo = getDbConnection();

// ---- Revenue trend: last 30 days, confirmed payments only ----
$revenueTrend = $pdo->query(
    "SELECT DATE(booked_at) AS d, COALESCE(SUM(final_amount),0) AS total
     FROM rentals
     WHERE payment_status = 'paid' AND booked_at >= (NOW() - INTERVAL 30 DAY)
     GROUP BY DATE(booked_at)
     ORDER BY d ASC"
)->fetchAll();
$revenueByDate = [];
foreach ($revenueTrend as $row) { $revenueByDate[$row['d']] = (float) $row['total']; }
$trendLabels = [];
$trendData = [];
for ($i = 29; $i >= 0; $i--) {
    $date = (new DateTimeImmutable("-$i days"))->format('Y-m-d');
    $trendLabels[] = (new DateTimeImmutable($date))->format('d M');
    $trendData[] = $revenueByDate[$date] ?? 0;
}

// ---- Bookings by vehicle type ----
$byType = $pdo->query(
    "SELECT v.vehicle_type, COUNT(*) AS cnt
     FROM rentals r JOIN vehicles v ON v.id = r.vehicle_id
     GROUP BY v.vehicle_type"
)->fetchAll();

// ---- Top 5 vehicles by bookings ----
$topVehicles = $pdo->query(
    "SELECT v.brand, v.model, COUNT(*) AS cnt
     FROM rentals r JOIN vehicles v ON v.id = r.vehicle_id
     GROUP BY r.vehicle_id
     ORDER BY cnt DESC LIMIT 5"
)->fetchAll();

// ---- Payment method split (confirmed payments only) ----
$byPayment = $pdo->query(
    "SELECT payment_method, COUNT(*) AS cnt, COALESCE(SUM(final_amount),0) AS total
     FROM rentals WHERE payment_status = 'paid'
     GROUP BY payment_method"
)->fetchAll();

// ---- Membership growth (last 6 months) ----
$membershipGrowth = $pdo->query(
    "SELECT DATE_FORMAT(purchased_at, '%Y-%m') AS ym, COUNT(*) AS cnt
     FROM memberships WHERE payment_status = 'paid' AND purchased_at >= (NOW() - INTERVAL 6 MONTH)
     GROUP BY ym ORDER BY ym ASC"
)->fetchAll();

// ---- Key stats ----
$avgRating = $pdo->query("SELECT ROUND(AVG(rating),2) FROM reviews")->fetchColumn();
$totalReviews = $pdo->query("SELECT COUNT(*) FROM reviews")->fetchColumn();
$cancelRate = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM rentals WHERE status='cancelled') AS cancelled,
        (SELECT COUNT(*) FROM rentals) AS total"
)->fetch();
$cancelPct = $cancelRate['total'] > 0 ? round(($cancelRate['cancelled'] / $cancelRate['total']) * 100, 1) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Analytics — Admin · Vehicle For You</title>
<link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="../assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="../assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="../assets/images/apple-touch-icon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
<script src="../assets/js/vendor/chart.umd.js"></script>
</head>
<body>
<div class="admin-layout">

  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <div class="admin-main">
    <div class="admin-topbar">
      <div style="display:flex;align-items:center;gap:14px;">
        <button class="admin-topbar__hamburger" id="sidebarToggle"><i class="fa-solid fa-bars"></i></button>
        <h1>Analytics</h1>
      </div>
    </div>

    <div class="admin-content">

      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:18px;margin-bottom:24px;">
        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--amber"><i class="fa-solid fa-star"></i></div>
          <div>
            <div class="stat-card__val"><?= $avgRating ?: '—' ?></div>
            <div class="stat-card__label">Avg Rating (<?= $totalReviews ?> reviews)</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--indigo"><i class="fa-solid fa-ban"></i></div>
          <div>
            <div class="stat-card__val"><?= $cancelPct ?>%</div>
            <div class="stat-card__label">Cancellation Rate</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--green"><i class="fa-solid fa-crown"></i></div>
          <div>
            <div class="stat-card__val"><?= array_sum(array_column($membershipGrowth, 'cnt')) ?></div>
            <div class="stat-card__label">New Members (6 months)</div>
          </div>
        </div>
      </div>

      <div class="panel" style="margin-bottom:24px;">
        <div class="panel__header"><span class="panel__title">Revenue Trend (Last 30 Days)</span></div>
        <div class="panel__body"><canvas id="revenueChart" height="80"></canvas></div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px;">
        <div class="panel">
          <div class="panel__header"><span class="panel__title">Bookings by Vehicle Type</span></div>
          <div class="panel__body"><canvas id="typeChart"></canvas></div>
        </div>
        <div class="panel">
          <div class="panel__header"><span class="panel__title">Payment Method Split</span></div>
          <div class="panel__body"><canvas id="paymentChart"></canvas></div>
        </div>
      </div>

      <div class="panel">
        <div class="panel__header"><span class="panel__title">Top 5 Vehicles by Bookings</span></div>
        <div class="panel__body"><canvas id="topVehiclesChart" height="100"></canvas></div>
      </div>

    </div>
  </div>
</div>

<script>
document.getElementById('sidebarToggle')?.addEventListener('click', () => {
  document.getElementById('adminSidebar').classList.toggle('is-open');
});

const chartColors = ['#f59e0b', '#6366f1', '#16a34a', '#ef4444', '#e2e8f0'];

// The admin panel uses a dark theme — Chart.js defaults to dark text/grid
// lines, which are invisible on a dark background. Override the defaults
// so labels, legends, and axis lines are actually visible.
Chart.defaults.color = '#94a3b8';
Chart.defaults.borderColor = 'rgba(255,255,255,0.08)';
Chart.defaults.font.family = "'Inter', system-ui, sans-serif";

new Chart(document.getElementById('revenueChart'), {
  type: 'line',
  data: {
    labels: <?= json_encode($trendLabels) ?>,
    datasets: [{
      label: 'Revenue (₹)',
      data: <?= json_encode($trendData) ?>,
      borderColor: '#f59e0b',
      backgroundColor: 'rgba(245,158,11,0.15)',
      fill: true,
      tension: 0.3,
      pointRadius: 2
    }]
  },
  options: {
    responsive: true,
    plugins: { legend: { display: false } },
    scales: {
      x: { ticks: { color: '#94a3b8' }, grid: { color: 'rgba(255,255,255,0.06)' } },
      y: { ticks: { color: '#94a3b8' }, grid: { color: 'rgba(255,255,255,0.06)' } }
    }
  }
});

new Chart(document.getElementById('typeChart'), {
  type: 'doughnut',
  data: {
    labels: <?= json_encode(array_column($byType, 'vehicle_type')) ?>,
    datasets: [{ data: <?= json_encode(array_map('intval', array_column($byType, 'cnt'))) ?>, backgroundColor: chartColors, borderColor: '#1e2434', borderWidth: 2 }]
  },
  options: { responsive: true, plugins: { legend: { labels: { color: '#e2e8f0' } } } }
});

new Chart(document.getElementById('paymentChart'), {
  type: 'pie',
  data: {
    labels: <?= json_encode(array_column($byPayment, 'payment_method')) ?>,
    datasets: [{ data: <?= json_encode(array_map('intval', array_column($byPayment, 'cnt'))) ?>, backgroundColor: ['#6366f1', '#f59e0b'], borderColor: '#1e2434', borderWidth: 2 }]
  },
  options: { responsive: true, plugins: { legend: { labels: { color: '#e2e8f0' } } } }
});

new Chart(document.getElementById('topVehiclesChart'), {
  type: 'bar',
  data: {
    labels: <?= json_encode(array_map(fn($v) => $v['brand'] . ' ' . $v['model'], $topVehicles)) ?>,
    datasets: [{ label: 'Bookings', data: <?= json_encode(array_map('intval', array_column($topVehicles, 'cnt'))) ?>, backgroundColor: '#f59e0b', borderRadius: 6 }]
  },
  options: {
    responsive: true,
    indexAxis: 'y',
    plugins: { legend: { display: false } },
    scales: {
      x: { ticks: { color: '#94a3b8' }, grid: { color: 'rgba(255,255,255,0.06)' } },
      y: { ticks: { color: '#e2e8f0' }, grid: { color: 'rgba(255,255,255,0.06)' } }
    }
  }
});
</script>
</body>
</html>
