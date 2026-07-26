<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/Csrf.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') Csrf::verify();

$pdo    = getDbConnection();
$userId = $_SESSION['user_id'];

// Fetch user data
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$stmt->execute(['id' => $userId]);
$user = $stmt->fetch();
if (!$user) { session_destroy(); header('Location: login.php'); exit; }

// Fetch rental history
$rStmt = $pdo->prepare(
    "SELECT r.*, v.brand, v.model, v.vehicle_type, v.image_path
     FROM rentals r
     JOIN vehicles v ON v.id = r.vehicle_id
     WHERE r.user_id = :uid
     ORDER BY r.booked_at DESC"
);
$rStmt->execute(['uid' => $userId]);
$rentals = $rStmt->fetchAll();

// Existing reviews keyed by rental_id (so we know which completed rentals already have one)
$reviewedRentalIds = [];
if (!empty($rentals)) {
    $rentalIds = array_column($rentals, 'id');
    $placeholders = implode(',', array_fill(0, count($rentalIds), '?'));
    $revStmt = $pdo->prepare("SELECT rental_id FROM reviews WHERE rental_id IN ($placeholders)");
    $revStmt->execute($rentalIds);
    $reviewedRentalIds = array_map('intval', $revStmt->fetchAll(PDO::FETCH_COLUMN));
}

// Mark notifications as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_notifications_read') {
    $pdo->prepare("UPDATE user_notifications SET is_read = 1 WHERE user_id = :uid AND is_read = 0")->execute(['uid' => $userId]);
    header('Location: profile.php');
    exit;
}

$notifStmt = $pdo->prepare(
    "SELECT * FROM user_notifications WHERE user_id = :uid ORDER BY created_at DESC LIMIT 10"
);
$notifStmt->execute(['uid' => $userId]);
$userNotifications = $notifStmt->fetchAll();
$unreadCount = 0;
foreach ($userNotifications as $n) { if (!$n['is_read']) $unreadCount++; }

function parseRentalDateTime(?string $value): ?DateTimeImmutable
{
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
 * Calculate the live deposit total for a rental (user-facing).
 * Returns ['deposit_total', 'live_fine', 'is_overdue', 'overdue_hours']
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

    $overdueHours       = ceil($overdueSeconds / 3600);
    $baseOverdueCharges = $overdueHours * ((float) $r['rent_per_day'] / 24.0);
    $liveFine           = round(($baseOverdueCharges * $multiplier) + $fixedFee, 2);

    return [
        'deposit_total' => round($finalAmount + $liveFine, 2),
        'live_fine'     => $liveFine,
        'is_overdue'    => true,
        'overdue_hours' => $overdueHours,
    ];
}

function formatDuration($days, $hours, $minutes)
{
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

$now = new DateTimeImmutable('now');
$lateMultiplier = (float) getSettingValue($pdo, 'late_fee_multiplier', 0.25);
$lateFixedFee   = (float) getSettingValue($pdo, 'late_fee_fixed', 500);
$activeBookings = 0;
$overdueBookings = 0;
$totalSpent = 0.0;

foreach ($rentals as $rental) {
    if ($rental['status'] === 'confirmed') {
        $activeBookings++;
    }

    $returnAt = parseRentalDateTime($rental['return_datetime']) ?? parseRentalDateTime($rental['booked_at']);
    if ($returnAt && $rental['status'] === 'confirmed' && $returnAt < $now) {
        $overdueBookings++;
    }

    $totalSpent += (float) $rental['final_amount'] + (float) ($rental['fine_amount'] ?? 0);
}

$avatar = strtoupper(substr($user['name'], 0, 1));
$adminUpiId = getSettingValue($pdo, 'admin_upi_id', 'vehicleforyou@upi');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?= htmlspecialchars(Csrf::token()) ?>">
<title>My Profile — Vehicle For You</title>
<link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<?php require_once __DIR__ . '/includes/login_notice.php'; ?>

<nav class="navbar">
  <div class="navbar__inner">
    <a href="index.php" class="navbar__logo">
      <div class="navbar__logo-icon"><img src="assets/images/logo.png" alt="Vehicle For You" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;"></div>
      <div class="navbar__logo-text">Vehicle <span>For You</span></div>
    </a>
    <div class="navbar__links">
      <a href="index.php" class="navbar__link">Fleet</a>
      <a href="profile.php" class="navbar__link navbar__link--active">My Profile</a>
      <a href="membership.php" class="navbar__link">My Membership</a>
      <a href="wishlist.php" class="navbar__link">Wishlist</a>
    </div>
    <div style="display:flex;align-items:center;gap:12px;">
      <div class="navbar__user">
        <div class="navbar__user-avatar" style="<?= $user['profile_pic'] ? 'padding:0;overflow:hidden;' : '' ?>">
          <?php if ($user['profile_pic']): ?>
            <img src="<?= htmlspecialchars($user['profile_pic']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%;">
          <?php else: ?>
            <?= $avatar ?>
          <?php endif; ?>
        </div>
        <span class="navbar__user-name"><?= htmlspecialchars(explode(' ', $user['name'])[0]) ?></span>
      </div>
      <a href="#" id="logoutBtn" class="navbar__link" style="font-size:13px;color:rgba(255,255,255,0.5);">
        <i class="fa-solid fa-right-from-bracket"></i>
      </a>
    </div>
  </div>
</nav>

<div class="profile-page">
  <div class="profile-hero">
    <div class="profile-avatar" id="avatarWrap" style="position:relative;cursor:pointer;<?= $user['profile_pic'] ? 'padding:0;overflow:hidden;' : '' ?>" title="Click to change your profile photo">
      <?php if ($user['profile_pic']): ?>
        <img id="avatarImg" src="<?= htmlspecialchars($user['profile_pic']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%;">
      <?php else: ?>
        <span id="avatarInitial"><?= $avatar ?></span>
      <?php endif; ?>
      <div id="avatarOverlay" style="position:absolute;inset:0;border-radius:50%;background:rgba(0,0,0,0.45);display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .2s;">
        <i class="fa-solid fa-camera" style="color:#fff;font-size:18px;"></i>
      </div>
      <input type="file" id="avatarInput" accept="image/jpeg,image/png,image/webp" style="display:none;">
    </div>
    <div class="profile-info">
      <h2><?= htmlspecialchars($user['name']) ?></h2>
      <p><i class="fa-solid fa-envelope" style="opacity:.5;margin-right:6px"></i><?= htmlspecialchars($user['email']) ?></p>
      <?php if ($user['phone']): ?>
      <p><i class="fa-solid fa-phone" style="opacity:.5;margin-right:6px"></i><?= htmlspecialchars($user['phone']) ?></p>
      <?php endif; ?>
      <?php if ($user['city']): ?>
      <p><i class="fa-solid fa-location-dot" style="opacity:.5;margin-right:6px"></i><?= htmlspecialchars($user['city']) ?></p>
      <?php endif; ?>
      <div class="tag">
        <i class="fa-solid fa-calendar"></i>
        Member since <?= date('M Y', strtotime($user['created_at'])) ?>
      </div>
    </div>
  </div>

  <div class="profile-stats">
    <div class="profile-stat">
      <div class="profile-stat__label">Active Bookings</div>
      <div class="profile-stat__value"><?= $activeBookings ?></div>
      <div class="profile-stat__meta">Currently confirmed rentals</div>
    </div>
    <div class="profile-stat">
      <div class="profile-stat__label">Overdue Alerts</div>
      <div class="profile-stat__value"><?= $overdueBookings ?></div>
      <div class="profile-stat__meta">Past the scheduled return time</div>
    </div>
    <div class="profile-stat">
      <div class="profile-stat__label">Total Spent</div>
      <div class="profile-stat__value">₹<?= number_format($totalSpent, 0) ?></div>
      <div class="profile-stat__meta">Includes fines where recorded</div>
    </div>
  </div>

  <?php if (!empty($userNotifications)): ?>
  <h2 class="profile-section-title" style="display:flex;align-items:center;justify-content:space-between;">
    <span>
      <i class="fa-solid fa-bell" style="color:var(--amber-dark);margin-right:8px"></i>
      Notifications <?php if ($unreadCount > 0): ?><span style="background:#ef4444;color:#fff;font-size:11px;padding:2px 8px;border-radius:999px;margin-left:6px;"><?= $unreadCount ?> new</span><?php endif; ?>
    </span>
    <?php if ($unreadCount > 0): ?>
    <form method="post" style="margin:0;"><?= Csrf::field() ?>
      <input type="hidden" name="action" value="mark_notifications_read">
      <button type="submit" style="background:none;border:none;color:var(--amber-dark);font-size:13px;font-weight:700;cursor:pointer;">Mark all read</button>
    </form>
    <?php endif; ?>
  </h2>
  <div style="display:grid;gap:10px;margin-bottom:32px;">
    <?php foreach ($userNotifications as $n): ?>
    <div style="display:flex;gap:12px;padding:14px 16px;border:1.5px solid <?= $n['is_read'] ? 'var(--slate-200,#e2e8f0)' : 'var(--amber-dark,#f59e0b)' ?>;border-radius:12px;background:<?= $n['is_read'] ? '#fff' : 'rgba(245,158,11,0.05)' ?>;">
      <div style="width:34px;height:34px;border-radius:10px;background:rgba(34,197,94,0.12);color:#16a34a;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
        <i class="fa-solid fa-circle-check"></i>
      </div>
      <div>
        <div style="font-weight:700;font-size:14px;margin-bottom:2px;"><?= htmlspecialchars($n['title']) ?></div>
        <div style="color:#64748b;font-size:13px;line-height:1.5;"><?= htmlspecialchars($n['message']) ?></div>
        <div style="color:#94a3b8;font-size:11px;margin-top:4px;"><?= date('d M Y, h:i A', strtotime($n['created_at'])) ?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <h2 class="profile-section-title">
    <i class="fa-solid fa-clock-rotate-left" style="color:var(--amber-dark);margin-right:8px"></i>
    My Bookings (<?= count($rentals) ?>)
  </h2>

  <?php if (empty($rentals)): ?>
  <div class="empty-state" style="padding:40px 20px;">
    <i class="fa-solid fa-car-on" style="font-size:40px;opacity:.3;display:block;margin-bottom:12px;"></i>
    <h3>No bookings yet</h3>
    <p>Book a vehicle from the <a href="index.php" style="color:var(--amber-dark);font-weight:700;">fleet page</a> to see your history here.</p>
  </div>
  <?php else: ?>
  <div class="rental-table-wrap">
    <table class="rental-table" aria-label="Rental history">
      <thead>
        <tr>
          <th>#</th>
          <th>Vehicle</th>
          <th>Duration</th>
          <th>Pickup</th>
          <th>Return</th>
          <th>Checked In</th>
          <th>Rental Fee</th>
          <th>Fine</th>
          <th style="background:rgba(245,158,11,0.1);color:#f59e0b;white-space:nowrap;">&#128176; Total at Deposit</th>
          <th>Status</th>
          <th>Date</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rentals as $i => $rental): ?>
        <?php
          $pickupAt    = parseRentalDateTime($rental['pickup_datetime']) ?? parseRentalDateTime($rental['booked_at']);
          $returnAt    = parseRentalDateTime($rental['return_datetime']);
          $checkInAt   = parseRentalDateTime($rental['returned_at']);
          $isOverdue   = $rental['status'] === 'confirmed' && $returnAt && $returnAt < $now;
          $statusLabel = $isOverdue ? 'Overdue' : ucfirst($rental['status']);
          $statusClass = $isOverdue ? 'status-overdue' : 'status-' . $rental['status'];
          $fineDisplay = !empty($rental['fine_amount']) ? '₹' . number_format($rental['fine_amount'], 0) : '—';
          $depositInfo = calcDepositTotal($rental, $now, $lateMultiplier, $lateFixedFee);
        ?>
        <tr>
          <td style="color:var(--slate-400);font-weight:600;"><?= $i + 1 ?></td>
          <td>
            <strong><?= htmlspecialchars($rental['brand'] . ' ' . $rental['model']) ?></strong>
            <br><small style="color:var(--slate-400)"><?= htmlspecialchars($rental['vehicle_type']) ?></small>
          </td>
          <td><?= formatDuration($rental['days'], $rental['hours'], $rental['minutes']) ?></td>
          <td><?= $pickupAt ? htmlspecialchars($pickupAt->format('d M Y, h:i A')) : '—' ?></td>
          <td><?= $returnAt ? htmlspecialchars($returnAt->format('d M Y, h:i A')) : '—' ?></td>
          <td><?= $checkInAt ? htmlspecialchars($checkInAt->format('d M Y, h:i A')) : '—' ?></td>
          <td><strong>₹<?= number_format($rental['final_amount'], 0) ?></strong></td>
          <td>
            <?php if ($depositInfo['live_fine'] > 0): ?>
              <strong style="color:#ef4444;">₹<?= number_format($depositInfo['live_fine'], 0) ?></strong>
              <?php if ($depositInfo['is_overdue']): ?>
                <div style="font-size:11px;color:var(--slate-400);margin-top:2px;"><?= $depositInfo['overdue_hours'] ?> hr late</div>
              <?php endif; ?>
            <?php else: ?>
              <?= $fineDisplay ?>
            <?php endif; ?>
            <?php if ($rental['status'] === 'completed' && (float) $rental['fine_amount'] > 0): ?>
              <div style="margin-top:6px;">
                <?php if ($rental['fine_payment_status'] === 'paid'): ?>
                  <span class="status-badge status-completed" style="font-size:10px;">Fine Paid</span>
                <?php elseif ($rental['fine_payment_status'] === 'pending_verification'): ?>
                  <span class="status-badge status-pending" style="font-size:10px;">Verification pending</span>
                <?php else: ?>
                  <button type="button" class="btn-pay-fine" data-rental-id="<?= $rental['id'] ?>" data-fine="<?= (float) $rental['fine_amount'] ?>"
                    style="font-size:11px;padding:4px 8px;border:none;border-radius:6px;background:#ef4444;color:#fff;font-weight:700;cursor:pointer;">
                    <i class="fa-solid fa-mobile-screen-button"></i> Pay via UPI
                  </button>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </td>
          <td style="background:rgba(245,158,11,0.07);">
            <?php if ($rental['status'] === 'confirmed' || $rental['status'] === 'completed'): ?>
              <div style="font-weight:800;font-size:15px;color:<?= $depositInfo['is_overdue'] ? '#ef4444' : '#f59e0b' ?>;white-space:nowrap;">
                ₹<?= number_format($depositInfo['deposit_total'], 0) ?>
              </div>
              <?php if ($depositInfo['is_overdue']): ?>
                <div style="font-size:11px;color:var(--slate-400);margin-top:3px;">
                  Rental ₹<?= number_format($rental['final_amount'], 0) ?> + Late fine ₹<?= number_format($depositInfo['live_fine'], 0) ?>
                </div>
              <?php elseif ((float)$rental['fine_amount'] > 0): ?>
                <div style="font-size:11px;color:var(--slate-400);margin-top:3px;">
                  Rental ₹<?= number_format($rental['final_amount'], 0) ?> + Fine ₹<?= number_format($rental['fine_amount'], 0) ?>
                </div>
              <?php endif; ?>
            <?php else: ?>
              <span style="color:var(--slate-400);font-size:12px;">—</span>
            <?php endif; ?>
          </td>
          <td>
            <span class="status-badge <?= $statusClass ?>"><?= $statusLabel ?></span>
            <?php if ($rental['status'] === 'confirmed' && $pickupAt && $pickupAt > $now): ?>
              <div style="margin-top:6px;">
                <button type="button" class="btn-cancel-booking" data-rental-id="<?= $rental['id'] ?>"
                  style="font-size:11px;padding:4px 8px;border:1px solid #ef4444;border-radius:6px;background:#fff;color:#ef4444;font-weight:700;cursor:pointer;">
                  <i class="fa-solid fa-xmark"></i> Cancel
                </button>
              </div>
            <?php endif; ?>
            <?php if ($rental['status'] === 'completed'): ?>
              <div style="margin-top:6px;">
                <?php if (in_array((int) $rental['id'], $reviewedRentalIds, true)): ?>
                  <span style="font-size:11px;color:#16a34a;font-weight:700;"><i class="fa-solid fa-check"></i> Reviewed</span>
                <?php else: ?>
                  <button type="button" class="btn-leave-review" data-rental-id="<?= $rental['id'] ?>"
                    style="font-size:11px;padding:4px 8px;border:1px solid #f59e0b;border-radius:6px;background:#fff;color:#f59e0b;font-weight:700;cursor:pointer;">
                    <i class="fa-solid fa-star"></i> Leave a review
                  </button>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </td>
          <td style="color:var(--slate-400);font-size:13px;">
            <?= date('d M Y', strtotime($rental['booked_at'])) ?>
            <?php if (in_array($rental['status'], ['confirmed', 'completed'], true)): ?>
              <div style="margin-top:6px;">
                <a href="invoice.php?rental_id=<?= $rental['id'] ?>" target="_blank"
                  style="font-size:11px;color:var(--amber-dark,#f59e0b);font-weight:700;text-decoration:none;">
                  <i class="fa-solid fa-file-pdf"></i> Invoice
                </a>
              </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- Review Modal -->
<div id="reviewModalOverlay" style="position:fixed;inset:0;background:rgba(15,23,42,0.6);display:none;align-items:center;justify-content:center;z-index:999;padding:20px;">
  <div style="background:#fff;border-radius:18px;padding:26px;width:100%;max-width:400px;">
    <h3 style="margin:0 0 16px;">Leave a Review</h3>
    <div id="reviewStars" style="display:flex;gap:8px;font-size:28px;color:#e2e8f0;cursor:pointer;margin-bottom:16px;">
      <i class="fa-solid fa-star" data-star="1"></i>
      <i class="fa-solid fa-star" data-star="2"></i>
      <i class="fa-solid fa-star" data-star="3"></i>
      <i class="fa-solid fa-star" data-star="4"></i>
      <i class="fa-solid fa-star" data-star="5"></i>
    </div>
    <textarea id="reviewComment" class="form-control" rows="3" placeholder="How was your experience? (optional)"></textarea>
    <div id="reviewError" style="color:#dc2626;font-size:12px;margin-top:6px;display:none;"></div>
    <div style="display:flex;gap:10px;margin-top:16px;">
      <button type="button" id="reviewModalCancel" class="btn-secondary" style="flex:1;">Cancel</button>
      <button type="button" id="reviewModalSubmit" class="btn-primary" style="flex:1;"><i class="fa-solid fa-check"></i> Submit Review</button>
    </div>
  </div>
</div>

<!-- Pay Fine Modal -->
<div id="fineModalOverlay" style="position:fixed;inset:0;background:rgba(15,23,42,0.6);display:none;align-items:center;justify-content:center;z-index:999;padding:20px;">
  <div style="background:#fff;border-radius:18px;padding:26px;width:100%;max-width:400px;">
    <h3 style="margin:0 0 4px;">Pay Late Fine</h3>
    <p id="fineModalAmount" style="color:#64748b;margin:0 0 16px;font-size:14px;"></p>
    <div style="padding:12px;background:#f8fafc;border-radius:10px;margin-bottom:14px;">
      <p style="margin:0 0 8px;font-size:13px;">Pay to this UPI ID, then enter your transaction ID:</p>
      <div style="display:flex;align-items:center;gap:8px;background:#fff;border:1px dashed #cbd5e1;border-radius:8px;padding:8px 10px;margin-bottom:10px;">
        <i class="fa-solid fa-qrcode"></i>
        <code style="font-weight:700;"><?= htmlspecialchars($adminUpiId) ?></code>
      </div>
      <input type="text" id="fineTransactionId" class="form-control" placeholder="UPI Transaction / Reference ID" autocomplete="off">
      <div id="fineTxnError" style="color:#dc2626;font-size:12px;margin-top:6px;display:none;"></div>
    </div>
    <div style="display:flex;gap:10px;">
      <button type="button" id="fineModalCancel" class="btn-secondary" style="flex:1;">Cancel</button>
      <button type="button" id="fineModalConfirm" class="btn-primary" style="flex:1;"><i class="fa-solid fa-check"></i> Submit Payment</button>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<script>
document.getElementById('logoutBtn')?.addEventListener('click', (e) => {
  e.preventDefault();
  fetch('ajax/auth.php', {
    method: 'POST',
    body: new URLSearchParams({ action: 'logout' }),
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
  }).then(() => window.location.href = 'index.php');
});

// ---- Profile picture upload ----
(function () {
  const wrap = document.getElementById('avatarWrap');
  const overlay = document.getElementById('avatarOverlay');
  const input = document.getElementById('avatarInput');
  if (!wrap || !input) return;

  wrap.addEventListener('mouseenter', () => overlay.style.opacity = '1');
  wrap.addEventListener('mouseleave', () => overlay.style.opacity = '0');
  wrap.addEventListener('click', () => input.click());

  input.addEventListener('change', () => {
    const file = input.files[0];
    if (!file) return;

    if (file.size > 3 * 1024 * 1024) {
      alert('Image must be under 3MB.');
      input.value = '';
      return;
    }

    overlay.style.opacity = '1';
    overlay.innerHTML = '<i class="fa-solid fa-spinner fa-spin" style="color:#fff;font-size:18px;"></i>';

    const fd = new FormData();
    fd.append('avatar', file);
    fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);

    fetch('ajax/upload_avatar.php', { method: 'POST', body: fd })
      .then(r => r.json())
      .then(data => {
        overlay.innerHTML = '<i class="fa-solid fa-camera" style="color:#fff;font-size:18px;"></i>';
        if (data.error) {
          alert(data.error);
          return;
        }
        window.location.reload();
      })
      .catch(() => {
        overlay.innerHTML = '<i class="fa-solid fa-camera" style="color:#fff;font-size:18px;"></i>';
        alert('Upload failed. Please try again.');
      });
  });
})();

// ---- Leave a Review modal ----
(function () {
  const overlay = document.getElementById('reviewModalOverlay');
  const starsWrap = document.getElementById('reviewStars');
  const stars = starsWrap ? Array.from(starsWrap.querySelectorAll('i')) : [];
  const commentEl = document.getElementById('reviewComment');
  const errorEl = document.getElementById('reviewError');
  const btnCancel = document.getElementById('reviewModalCancel');
  const btnSubmit = document.getElementById('reviewModalSubmit');
  let currentRentalId = null;
  let selectedRating = 0;

  function paintStars(n) {
    stars.forEach(s => {
      const val = parseInt(s.dataset.star, 10);
      s.style.color = val <= n ? '#f59e0b' : '#e2e8f0';
    });
  }

  stars.forEach(s => {
    s.addEventListener('mouseenter', () => paintStars(parseInt(s.dataset.star, 10)));
    s.addEventListener('click', () => { selectedRating = parseInt(s.dataset.star, 10); paintStars(selectedRating); });
  });
  starsWrap?.addEventListener('mouseleave', () => paintStars(selectedRating));

  document.querySelectorAll('.btn-leave-review').forEach(btn => {
    btn.addEventListener('click', () => {
      currentRentalId = btn.dataset.rentalId;
      selectedRating = 0;
      paintStars(0);
      if (commentEl) commentEl.value = '';
      if (errorEl) errorEl.style.display = 'none';
      overlay.style.display = 'flex';
    });
  });

  btnCancel?.addEventListener('click', () => overlay.style.display = 'none');
  overlay?.addEventListener('click', (e) => { if (e.target === overlay) overlay.style.display = 'none'; });

  btnSubmit?.addEventListener('click', () => {
    if (selectedRating < 1) {
      if (errorEl) { errorEl.textContent = 'Please select a star rating.'; errorEl.style.display = 'block'; }
      return;
    }
    btnSubmit.disabled = true;
    btnSubmit.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Submitting…';

    fetch('ajax/review.php', {
      method: 'POST',
      body: new URLSearchParams({
        rental_id: currentRentalId,
        rating: selectedRating,
        comment: commentEl ? commentEl.value.trim() : '',
        csrf_token: document.querySelector('meta[name="csrf-token"]').content
      }),
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
    })
      .then(r => r.json())
      .then(data => {
        btnSubmit.disabled = false;
        btnSubmit.innerHTML = '<i class="fa-solid fa-check"></i> Submit Review';
        if (data.error) {
          if (errorEl) { errorEl.textContent = data.error; errorEl.style.display = 'block'; }
          return;
        }
        overlay.style.display = 'none';
        window.location.reload();
      })
      .catch(() => {
        btnSubmit.disabled = false;
        btnSubmit.innerHTML = '<i class="fa-solid fa-check"></i> Submit Review';
        if (errorEl) { errorEl.textContent = 'Something went wrong. Please try again.'; errorEl.style.display = 'block'; }
      });
  });
})();

// ---- Cancel Booking ----
document.querySelectorAll('.btn-cancel-booking').forEach(btn => {
  btn.addEventListener('click', () => {
    if (!confirm('Are you sure you want to cancel this booking?')) return;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
    fetch('ajax/cancel_booking.php', {
      method: 'POST',
      body: new URLSearchParams({ rental_id: btn.dataset.rentalId, csrf_token: document.querySelector('meta[name="csrf-token"]').content }),
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
    })
      .then(r => r.json())
      .then(data => {
        if (data.error) {
          alert(data.error);
          btn.disabled = false;
          btn.innerHTML = '<i class="fa-solid fa-xmark"></i> Cancel';
          return;
        }
        window.location.reload();
      })
      .catch(() => {
        alert('Something went wrong. Please try again.');
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-xmark"></i> Cancel';
      });
  });
});

// ---- Pay Fine modal ----
(function () {
  const overlay = document.getElementById('fineModalOverlay');
  const amountEl = document.getElementById('fineModalAmount');
  const txnEl = document.getElementById('fineTransactionId');
  const txnError = document.getElementById('fineTxnError');
  const btnCancel = document.getElementById('fineModalCancel');
  const btnConfirm = document.getElementById('fineModalConfirm');
  let currentRentalId = null;

  document.querySelectorAll('.btn-pay-fine').forEach(btn => {
    btn.addEventListener('click', () => {
      currentRentalId = btn.dataset.rentalId;
      if (amountEl) amountEl.textContent = `Fine amount: ₹${Number(btn.dataset.fine).toLocaleString('en-IN')}`;
      if (txnEl) txnEl.value = '';
      if (txnError) txnError.style.display = 'none';
      overlay.style.display = 'flex';
    });
  });

  btnCancel?.addEventListener('click', () => overlay.style.display = 'none');
  overlay?.addEventListener('click', (e) => { if (e.target === overlay) overlay.style.display = 'none'; });

  btnConfirm?.addEventListener('click', () => {
    const transactionId = (txnEl?.value || '').trim();
    if (transactionId.length < 4) {
      if (txnError) {
        txnError.textContent = 'Please enter a valid UPI transaction ID (min 4 characters).';
        txnError.style.display = 'block';
      }
      txnEl?.focus();
      return;
    }

    btnConfirm.disabled = true;
    btnConfirm.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Submitting…';

    fetch('ajax/pay_fine.php', {
      method: 'POST',
      body: new URLSearchParams({ rental_id: currentRentalId, transaction_id: transactionId, csrf_token: document.querySelector('meta[name="csrf-token"]').content }),
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
    })
      .then(r => r.json())
      .then(data => {
        btnConfirm.disabled = false;
        btnConfirm.innerHTML = '<i class="fa-solid fa-check"></i> Submit Payment';
        if (data.error) {
          if (txnError) { txnError.textContent = data.error; txnError.style.display = 'block'; }
          return;
        }
        overlay.style.display = 'none';
        window.location.reload();
      })
      .catch(() => {
        btnConfirm.disabled = false;
        btnConfirm.innerHTML = '<i class="fa-solid fa-check"></i> Submit Payment';
        if (txnError) { txnError.textContent = 'Something went wrong. Please try again.'; txnError.style.display = 'block'; }
      });
  });
})();
</script>
</body>
</html>
