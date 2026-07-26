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

  function parseRentalDateTime(?string $value): ?DateTimeImmutable {
    if (!$value) {
      return null;
    }

    try {
      return new DateTimeImmutable($value);
    } catch (Throwable $e) {
      return null;
    }
  }

  function getSettingValue(PDO $pdo, string $key, $default)
  {
    try {
      $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :k LIMIT 1');
      $stmt->execute(['k' => $key]);
      $value = $stmt->fetchColumn();
      return $value !== false ? $value : $default;
    } catch (Throwable $e) {
      return $default;
    }
  }

  /**
   * Calculate the live deposit total for a rental.
   * For confirmed/overdue: final_amount + overdue charges.
   * For completed: final_amount + stored fine_amount.
   * Returns an array: ['deposit_total', 'live_fine', 'is_overdue', 'overdue_hours']
   */
  function calcDepositTotal(array $r, DateTimeImmutable $now, float $multiplier, float $fixedFee): array
  {
    $finalAmount = (float) $r['final_amount'];
    $storedFine  = (float) ($r['fine_amount'] ?? 0);

    if ($r['status'] === 'completed') {
      return [
        'deposit_total' => $finalAmount + $storedFine,
        'live_fine'     => $storedFine,
        'is_overdue'    => false,
        'overdue_hours' => 0,
      ];
    }

    if ($r['status'] !== 'confirmed') {
      return [
        'deposit_total' => $finalAmount,
        'live_fine'     => 0.0,
        'is_overdue'    => false,
        'overdue_hours' => 0,
      ];
    }

    $returnAt = parseRentalDateTime($r['return_datetime']) ?? parseRentalDateTime($r['booked_at']);
    if (!$returnAt) {
      return [
        'deposit_total' => $finalAmount,
        'live_fine'     => 0.0,
        'is_overdue'    => false,
        'overdue_hours' => 0,
      ];
    }

    $overdueSeconds = max(0, $now->getTimestamp() - $returnAt->getTimestamp());
    if ($overdueSeconds <= 0) {
      return [
        'deposit_total' => $finalAmount,
        'live_fine'     => 0.0,
        'is_overdue'    => false,
        'overdue_hours' => 0,
      ];
    }

    $overdueHours        = ceil($overdueSeconds / 3600);
    $baseOverdueCharges  = $overdueHours * ((float) $r['rent_per_day'] / 24.0);
    $liveFine            = round(($baseOverdueCharges * $multiplier) + $fixedFee, 2);

    return [
      'deposit_total' => round($finalAmount + $liveFine, 2),
      'live_fine'     => $liveFine,
      'is_overdue'    => true,
      'overdue_hours' => $overdueHours,
    ];
  }

$pdo = getDbConnection();
$lateMultiplier = (float) getSettingValue($pdo, 'late_fee_multiplier', 0.25);
$lateFixedFee   = (float) getSettingValue($pdo, 'late_fee_fixed', 500);

  if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_returned') {
    $rentalId = filter_input(INPUT_POST, 'rental_id', FILTER_VALIDATE_INT);
    if ($rentalId) {
      $stmt = $pdo->prepare(
        "SELECT r.*, u.name AS uname, v.brand, v.model
         FROM rentals r
         JOIN users u ON u.id = r.user_id
         JOIN vehicles v ON v.id = r.vehicle_id
         WHERE r.id = :id LIMIT 1"
      );
      $stmt->execute(['id' => $rentalId]);
      $rental = $stmt->fetch();

      if ($rental) {
        $now = new DateTimeImmutable('now');
        $returnAt = parseRentalDateTime($rental['return_datetime']) ?? parseRentalDateTime($rental['booked_at']);
        if (!$returnAt) {
          $returnAt = $now;
        }

        $multiplier = (float) getSettingValue($pdo, 'late_fee_multiplier', 0.25);
        $fixedFee   = (float) getSettingValue($pdo, 'late_fee_fixed', 500);
        $fineAmount = 0.0;
        $overdueSeconds = max(0, $now->getTimestamp() - $returnAt->getTimestamp());

        if ($overdueSeconds > 0) {
          $baseOverdueCharges = ceil($overdueSeconds / 3600) * ((float) $rental['rent_per_day'] / 24.0);
          $fineAmount = ($baseOverdueCharges * $multiplier) + $fixedFee;
        }

        $update = $pdo->prepare(
          "UPDATE rentals
           SET status = 'completed', returned_at = :returned_at, fine_amount = :fine
           WHERE id = :id"
        );
        $update->execute([
          'returned_at' => $now->format('Y-m-d H:i:s'),
          'fine' => round($fineAmount, 2),
          'id' => $rentalId,
        ]);

        $note = $pdo->prepare(
          "INSERT INTO admin_notifications (type, title, message, rental_id)
           VALUES ('return', :title, :message, :rid)"
        );
        $note->execute([
          'title' => 'Vehicle checked in',
          'message' => sprintf(
            '%s %s returned by %s. Fine: ₹%s.',
            $rental['brand'],
            $rental['model'],
            $rental['uname'],
            number_format($fineAmount, 2)
          ),
          'rid' => $rentalId,
        ]);
      }
    }

    $redirect = 'rentals.php';
    if (!empty($_SERVER['QUERY_STRING'])) {
      $redirect .= '?' . $_SERVER['QUERY_STRING'];
    }
    header('Location: ' . $redirect);
    exit;
  }

  // Confirm a rental's payment: COD "cash deposited" or UPI "verified".
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_payment') {
    $rentalId = filter_input(INPUT_POST, 'rental_id', FILTER_VALIDATE_INT);
    if ($rentalId) {
      $stmt = $pdo->prepare(
        "SELECT r.*, u.name AS uname, v.brand, v.model
         FROM rentals r
         JOIN users u ON u.id = r.user_id
         JOIN vehicles v ON v.id = r.vehicle_id
         WHERE r.id = :id LIMIT 1"
      );
      $stmt->execute(['id' => $rentalId]);
      $rental = $stmt->fetch();

      if ($rental && $rental['payment_status'] !== 'paid') {
        $update = $pdo->prepare(
          "UPDATE rentals
           SET payment_status = 'paid', payment_confirmed_at = :now, payment_confirmed_by = :by
           WHERE id = :id"
        );
        $update->execute([
          'now' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
          'by'  => $_SESSION['admin_user'] ?? 'admin',
          'id'  => $rentalId,
        ]);

        $label = $rental['payment_method'] === 'UPI' ? 'UPI payment verified' : 'Cash deposit confirmed';
        $note = $pdo->prepare(
          "INSERT INTO admin_notifications (type, title, message, rental_id)
           VALUES ('payment_confirmed', :title, :message, :rid)"
        );
        $note->execute([
          'title'   => $label,
          'message' => sprintf('%s for %s %s (booked by %s).', $label, $rental['brand'], $rental['model'], $rental['uname']),
          'rid'     => $rentalId,
        ]);

        // Notify the user too, with booking / pickup / deposit dates.
        $userNote = $pdo->prepare(
          "INSERT INTO user_notifications (user_id, type, title, message, rental_id)
           VALUES (:uid, 'payment_confirmed', :title, :message, :rid)"
        );
        $userNote->execute([
          'uid'     => $rental['user_id'],
          'title'   => $label,
          'message' => sprintf(
            'Your %s payment for %s %s has been confirmed. Booked on %s, pickup on %s. Deposit confirmed on %s.',
            $rental['payment_method'],
            $rental['brand'],
            $rental['model'],
            date('d M Y', strtotime($rental['booked_at'])),
            $rental['pickup_datetime'] ? date('d M Y', strtotime($rental['pickup_datetime'])) : '—',
            (new DateTimeImmutable('now'))->format('d M Y')
          ),
          'rid'     => $rentalId,
        ]);

        try {
          require_once __DIR__ . '/../includes/Mailer.php';
          $uStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :id');
          $uStmt->execute(['id' => $rental['user_id']]);
          $emailUser = $uStmt->fetch();
          if ($emailUser) {
            $body = sprintf(
              '<p>Hi %s,</p><p>%s for your <strong>%s %s</strong> booking (₹%s).</p><p>Thank you for choosing Vehicle For You!</p>',
              htmlspecialchars($emailUser['name']),
              htmlspecialchars($label),
              htmlspecialchars($rental['brand']),
              htmlspecialchars($rental['model']),
              number_format((float) $rental['final_amount'], 2)
            );
            Mailer::send($emailUser['email'], $emailUser['name'], $label . ' — Vehicle For You', Mailer::wrap($label, $body));
          }
        } catch (Throwable $e) {
          // Email is best-effort only.
        }
      }
    }

    $redirect = 'rentals.php';
    if (!empty($_SERVER['QUERY_STRING'])) {
      $redirect .= '?' . $_SERVER['QUERY_STRING'];
    }
    header('Location: ' . $redirect);
    exit;
  }

  // Confirm a fine's UPI payment
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_fine_payment') {
    $rentalId = filter_input(INPUT_POST, 'rental_id', FILTER_VALIDATE_INT);
    if ($rentalId) {
      $stmt = $pdo->prepare(
        "SELECT r.*, u.name AS uname, v.brand, v.model
         FROM rentals r
         JOIN users u ON u.id = r.user_id
         JOIN vehicles v ON v.id = r.vehicle_id
         WHERE r.id = :id LIMIT 1"
      );
      $stmt->execute(['id' => $rentalId]);
      $rental = $stmt->fetch();

      if ($rental && $rental['fine_payment_status'] !== 'paid') {
        $update = $pdo->prepare(
          "UPDATE rentals SET fine_payment_status = 'paid', fine_confirmed_at = :now WHERE id = :id"
        );
        $update->execute([
          'now' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
          'id'  => $rentalId,
        ]);

        $note = $pdo->prepare(
          "INSERT INTO admin_notifications (type, title, message, rental_id)
           VALUES ('payment_confirmed', :title, :message, :rid)"
        );
        $note->execute([
          'title'   => 'Fine payment verified',
          'message' => sprintf('Fine payment verified for %s %s (booked by %s).', $rental['brand'], $rental['model'], $rental['uname']),
          'rid'     => $rentalId,
        ]);

        $userNote = $pdo->prepare(
          "INSERT INTO user_notifications (user_id, type, title, message, rental_id)
           VALUES (:uid, 'payment_confirmed', 'Fine payment verified', :message, :rid)"
        );
        $userNote->execute([
          'uid'     => $rental['user_id'],
          'message' => sprintf('Your ₹%s late fine for %s %s has been verified. Thank you!', number_format((float) $rental['fine_amount'], 0), $rental['brand'], $rental['model']),
          'rid'     => $rentalId,
        ]);

        try {
          require_once __DIR__ . '/../includes/Mailer.php';
          $uStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :id');
          $uStmt->execute(['id' => $rental['user_id']]);
          $emailUser = $uStmt->fetch();
          if ($emailUser) {
            $body = sprintf(
              '<p>Hi %s,</p><p>Your late fine payment of <strong>₹%s</strong> for <strong>%s %s</strong> has been verified. Thank you!</p>',
              htmlspecialchars($emailUser['name']),
              number_format((float) $rental['fine_amount'], 2),
              htmlspecialchars($rental['brand']),
              htmlspecialchars($rental['model'])
            );
            Mailer::send($emailUser['email'], $emailUser['name'], 'Fine Payment Verified — Vehicle For You', Mailer::wrap('Fine Payment Verified', $body));
          }
        } catch (Throwable $e) {
          // Email is best-effort only.
        }
      }
    }

    $redirect = 'rentals.php';
    if (!empty($_SERVER['QUERY_STRING'])) {
      $redirect .= '?' . $_SERVER['QUERY_STRING'];
    }
    header('Location: ' . $redirect);
    exit;
  }

// Filters
$statusFilter = $_GET['status'] ?? 'all';
$search       = trim($_GET['search'] ?? '');

$sql    = "SELECT r.*, u.name AS uname, u.email AS uemail, v.brand, v.model, v.vehicle_type
           FROM rentals r
           JOIN users u ON u.id = r.user_id
           JOIN vehicles v ON v.id = r.vehicle_id
           WHERE 1=1";
$params = [];

if ($statusFilter !== 'all' && in_array($statusFilter, ['pending','confirmed','completed','cancelled'])) {
    $sql .= " AND r.status = :st";
    $params['st'] = $statusFilter;
}
if ($search) {
    $sql .= " AND (u.name LIKE :s OR v.brand LIKE :s OR v.model LIKE :s)";
    $params['s'] = '%' . $search . '%';
}
$sql .= " ORDER BY r.booked_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rentals = $stmt->fetchAll();

// Revenue stats
// Real revenue only counts rentals whose payment has actually been confirmed —
// a COD booking counts as ₹0 until the admin marks the cash deposited, and a
// UPI booking counts as ₹0 until the admin verifies the transaction ID.
$revenue = $pdo->query(
  "SELECT COALESCE(SUM(final_amount),0) FROM rentals WHERE status IN ('confirmed','completed') AND payment_status='paid'"
)->fetchColumn();
$pendingRevenue = $pdo->query(
  "SELECT COALESCE(SUM(final_amount),0) FROM rentals WHERE status IN ('confirmed','completed') AND payment_status!='paid'"
)->fetchColumn();
$count   = $pdo->query("SELECT COUNT(*) FROM rentals")->fetchColumn();
$now     = new DateTimeImmutable('now');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Rentals — Admin · Vehicle For You</title>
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
        <h1>Rentals</h1>
        <a href="export_csv.php?type=rentals" class="btn btn--ghost btn--sm" style="margin-left:12px;">
          <i class="fa-solid fa-file-csv"></i> Export CSV
        </a>
      </div>
      <div class="admin-topbar__actions">
        <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;">
          <div class="search-input-wrap">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" name="search" class="search-input" placeholder="Search customer or vehicle…"
              value="<?= htmlspecialchars($search) ?>" autocomplete="off">
          </div>
          <select name="status" class="form-control" style="width:auto;font-size:13px;padding:8px 14px;" onchange="this.form.submit()">
            <option value="all" <?= $statusFilter==='all'?'selected':'' ?>>All Status</option>
            <option value="confirmed"  <?= $statusFilter==='confirmed' ?'selected':'' ?>>Confirmed</option>
            <option value="pending"    <?= $statusFilter==='pending'   ?'selected':'' ?>>Pending</option>
            <option value="completed"  <?= $statusFilter==='completed' ?'selected':'' ?>>Completed</option>
            <option value="cancelled"  <?= $statusFilter==='cancelled' ?'selected':'' ?>>Cancelled</option>
          </select>
          <button type="submit" class="btn btn--ghost btn--sm"><i class="fa-solid fa-filter"></i></button>
        </form>
      </div>
    </div>

    <div class="admin-content">

      <!-- Quick stats -->
      <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:18px;margin-bottom:24px;">
        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--green"><i class="fa-solid fa-calendar-check"></i></div>
          <div>
            <div class="stat-card__val"><?= $count ?></div>
            <div class="stat-card__label">Total Rentals</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--orange"><i class="fa-solid fa-indian-rupee-sign"></i></div>
          <div>
            <div class="stat-card__val">₹<?= number_format($revenue, 0) ?></div>
            <div class="stat-card__label">Total Revenue (confirmed payments)</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--amber"><i class="fa-solid fa-clock"></i></div>
          <div>
            <div class="stat-card__val">₹<?= number_format($pendingRevenue, 0) ?></div>
            <div class="stat-card__label">Pending (COD/UPI awaiting confirm)</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--amber"><i class="fa-solid fa-hourglass-half"></i></div>
          <div>
            <div class="stat-card__val"><?= count($rentals) ?></div>
            <div class="stat-card__label">Filtered Results</div>
          </div>
        </div>
      </div>

      <div class="panel">
        <div class="panel__header">
          <span class="panel__title">Booking Records (<?= count($rentals) ?>)</span>
          <?php if ($search || $statusFilter!=='all'): ?>
          <a href="rentals.php" class="btn btn--ghost btn--sm"><i class="fa-solid fa-xmark"></i> Clear filters</a>
          <?php endif; ?>
        </div>
        <div class="panel__body" style="overflow-x:auto;">
          <table class="admin-table">
            <thead>
              <tr>
                <th>#</th>
                <th>Customer</th>
                <th>Vehicle</th>
                <th>Type</th>
                <th>Duration</th>
                <th>Pickup</th>
                <th>Return</th>
                <th>Checked In</th>
                <th>Rate/Day</th>
                <th>Discount</th>
                <th>Final</th>
                <th>Fine</th>
                <th style="background:rgba(245,158,11,0.12);color:var(--a-accent);white-space:nowrap;">💰 Deposit Total</th>
                <th>Payment</th>
                <th>Status</th>
                <th>Booked At</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($rentals)): ?>
              <tr class="empty-row"><td colspan="17"><i class="fa-solid fa-inbox"></i> No rentals found</td></tr>
              <?php else: foreach ($rentals as $r): ?>
              <?php
                $pickupAt    = parseRentalDateTime($r['pickup_datetime']) ?? parseRentalDateTime($r['booked_at']);
                $returnAt    = parseRentalDateTime($r['return_datetime']);
                $checkInAt   = parseRentalDateTime($r['returned_at']);
                $isOverdue   = $r['status'] === 'confirmed' && $returnAt && $returnAt < $now;
                $depositInfo = calcDepositTotal($r, $now, $lateMultiplier, $lateFixedFee);
              ?>
              <tr>
                <td class="text-muted fw-bold">#<?= $r['id'] ?></td>
                <td>
                  <div class="fw-bold"><?= htmlspecialchars($r['uname']) ?></div>
                  <div class="text-muted" style="font-size:12px;"><?= htmlspecialchars($r['uemail']) ?></div>
                </td>
                <td class="fw-bold"><?= htmlspecialchars($r['brand'].' '.$r['model']) ?></td>
                <td><span class="badge badge--<?= strtolower($r['vehicle_type']) ?>">
                  <?= $r['vehicle_type'] ?>
                </span></td>
                <td><?= formatDuration($r['days'], $r['hours'], $r['minutes']) ?></td>
                <td><?= $pickupAt ? $pickupAt->format('d M Y, h:i A') : '—' ?></td>
                <td><?= $returnAt ? $returnAt->format('d M Y, h:i A') : '—' ?></td>
                <td><?= $checkInAt ? $checkInAt->format('d M Y, h:i A') : '—' ?></td>
                <td>₹<?= number_format($r['rent_per_day'], 0) ?></td>
                <td class="text-success">-<?= $r['discount_pct'] ?>%</td>
                <td class="fw-bold">₹<?= number_format($r['final_amount'], 0) ?></td>
                <td>
                  <?php if ($depositInfo['live_fine'] > 0): ?>
                    <strong style="color:var(--a-danger);">₹<?= number_format($depositInfo['live_fine'], 0) ?></strong>
                    <?php if ($depositInfo['is_overdue']): ?>
                      <div style="font-size:10px;color:var(--a-muted);margin-top:2px;"><?= $depositInfo['overdue_hours'] ?> hr overdue</div>
                    <?php endif; ?>
                  <?php else: ?>
                    <?= !empty($r['fine_amount']) ? '<strong style="color:var(--a-danger);">₹' . number_format($r['fine_amount'], 0) . '</strong>' : '—' ?>
                  <?php endif; ?>
                  <?php if ($r['status'] === 'completed' && (float) $r['fine_amount'] > 0): ?>
                    <div style="margin-top:6px;">
                      <?php if ($r['fine_payment_status'] === 'paid'): ?>
                        <span class="status-badge status-completed" style="font-size:10px;">Fine Paid</span>
                      <?php elseif ($r['fine_payment_status'] === 'pending_verification'): ?>
                        <div style="font-size:10px;color:var(--a-muted);margin-bottom:3px;">Txn: <?= htmlspecialchars($r['fine_transaction_id'] ?? '') ?></div>
                        <form method="post" style="margin:0;"><?= Csrf::field() ?>
                          <input type="hidden" name="action" value="confirm_fine_payment">
                          <input type="hidden" name="rental_id" value="<?= $r['id'] ?>">
                          <button type="submit" class="btn btn--primary btn--sm" style="font-size:11px;padding:4px 8px;" onclick="return confirm('Confirm you have verified this UPI fine payment?')">
                            <i class="fa-solid fa-check"></i> Verify Fine
                          </button>
                        </form>
                      <?php else: ?>
                        <span class="status-badge status-pending" style="font-size:10px;">Fine unpaid</span>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td style="background:rgba(245,158,11,0.07);">
                  <?php if ($r['status'] === 'confirmed' || $r['status'] === 'completed'): ?>
                    <div style="font-weight:800;font-size:15px;color:<?= $depositInfo['is_overdue'] ? 'var(--a-danger)' : 'var(--a-accent)' ?>;white-space:nowrap;">
                      ₹<?= number_format($depositInfo['deposit_total'], 0) ?>
                    </div>
                    <?php if ($depositInfo['is_overdue']): ?>
                      <div style="font-size:10px;color:var(--a-muted);margin-top:2px;" title="Rental: ₹<?= number_format($r['final_amount'],0) ?> + Fine: ₹<?= number_format($depositInfo['live_fine'],0) ?>">
                        ₹<?= number_format($r['final_amount'],0) ?> + late fine
                      </div>
                    <?php elseif ($depositInfo['live_fine'] == 0 && (float)$r['fine_amount'] > 0): ?>
                      <div style="font-size:10px;color:var(--a-muted);margin-top:2px;">
                        ₹<?= number_format($r['final_amount'],0) ?> + ₹<?= number_format($r['fine_amount'],0) ?> fine
                      </div>
                    <?php endif; ?>
                  <?php else: ?>
                    <span style="color:var(--a-muted);font-size:12px;">—</span>
                  <?php endif; ?>
                </td>
                <td style="white-space:nowrap;">
                  <span class="badge" style="background:<?= $r['payment_method']==='UPI' ? 'rgba(99,102,241,0.15);color:#6366f1' : 'rgba(107,114,128,0.15);color:#6b7280' ?>;">
                    <?= $r['payment_method'] === 'UPI' ? '📱 UPI' : '💵 COD' ?>
                  </span>
                  <?php if ($r['payment_method'] === 'UPI' && !empty($r['transaction_id'])): ?>
                    <div style="font-size:11px;color:var(--a-muted);margin-top:3px;">Txn: <?= htmlspecialchars($r['transaction_id']) ?></div>
                  <?php endif; ?>
                  <div style="margin-top:4px;">
                    <?php if ($r['payment_status'] === 'paid'): ?>
                      <span class="status-badge status-completed" style="font-size:10px;">✔ Paid</span>
                    <?php elseif ($r['payment_status'] === 'pending_verification'): ?>
                      <span class="status-badge status-pending" style="font-size:10px;">Awaiting verification</span>
                    <?php else: ?>
                      <span class="status-badge status-pending" style="font-size:10px;">Unpaid</span>
                    <?php endif; ?>
                  </div>
                  <?php if ($r['payment_status'] !== 'paid'): ?>
                  <form method="post" style="margin:6px 0 0;"><?= Csrf::field() ?>
                    <input type="hidden" name="action" value="confirm_payment">
                    <input type="hidden" name="rental_id" value="<?= $r['id'] ?>">
                    <button type="submit" class="btn btn--primary btn--sm" style="font-size:11px;padding:4px 8px;"
                      onclick="return confirm('<?= $r['payment_method'] === 'UPI' ? 'Confirm you have verified this UPI transaction in your bank/UPI app?' : 'Confirm the customer has physically deposited the cash?' ?>')">
                      <i class="fa-solid fa-check"></i> <?= $r['payment_method'] === 'UPI' ? 'Verify UPI' : 'Confirm Cash' ?>
                    </button>
                  </form>
                  <?php endif; ?>
                </td>
                <td><span class="status-badge <?= $isOverdue ? 'status-overdue' : 'status-' . $r['status'] ?>"><?= $isOverdue ? 'Overdue' : ucfirst($r['status']) ?></span></td>
                <td class="text-muted" style="font-size:13px;">
                  <?= date('d M Y', strtotime($r['booked_at'])) ?><br>
                  <small><?= date('h:i A', strtotime($r['booked_at'])) ?></small>
                </td>
                <td>
                  <?php if ($r['status'] === 'confirmed'): ?>
                  <form method="post" style="margin:0;"><?= Csrf::field() ?>
                    <input type="hidden" name="action" value="mark_returned">
                    <input type="hidden" name="rental_id" value="<?= $r['id'] ?>">
                    <button type="submit" class="btn btn--primary btn--sm" onclick="return confirm('Mark this rental as returned?')">
                      <i class="fa-solid fa-clipboard-check"></i> Mark Returned
                    </button>
                  </form>
                  <?php else: ?>
                  <span class="text-muted" style="font-size:12px;">No action</span>
                  <?php endif; ?>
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
