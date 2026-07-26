<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/database.php';

$pdo    = getDbConnection();
$userId = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$stmt->execute(['id' => $userId]);
$user = $stmt->fetch();
if (!$user) { session_destroy(); header('Location: login.php'); exit; }

// Current / most recent membership (active takes priority)
$mStmt = $pdo->prepare(
    "SELECT m.*, p.name AS plan_name, p.discount_pct, p.duration_days
     FROM memberships m
     JOIN membership_plans p ON p.id = m.plan_id
     WHERE m.user_id = :uid
     ORDER BY (m.payment_status = 'paid' AND m.expires_at > NOW()) DESC, m.purchased_at DESC
     LIMIT 1"
);
$mStmt->execute(['uid' => $userId]);
$membership = $mStmt->fetch();

$now = new DateTimeImmutable('now');
$isActiveMember = false;
$expiresAt = null;
if ($membership && $membership['payment_status'] === 'paid') {
    $expiresAt = new DateTimeImmutable($membership['expires_at']);
    $isActiveMember = $expiresAt > $now;
}

// All membership purchase history
$historyStmt = $pdo->prepare(
    "SELECT m.*, p.name AS plan_name FROM memberships m
     JOIN membership_plans p ON p.id = m.plan_id
     WHERE m.user_id = :uid ORDER BY m.purchased_at DESC"
);
$historyStmt->execute(['uid' => $userId]);
$history = $historyStmt->fetchAll();

// Available plans
$plans = $pdo->query("SELECT * FROM membership_plans WHERE is_active = 1 ORDER BY price ASC")->fetchAll();

// Member-only perks (only fetched/shown if the user is an active member)
$perks = [];
if ($isActiveMember) {
    $perks = $pdo->query(
        "SELECT * FROM member_perks WHERE is_active = 1 AND (valid_until IS NULL OR valid_until >= CURDATE()) ORDER BY created_at DESC"
    )->fetchAll();
}

$avatar = strtoupper(substr($user['name'], 0, 1));
$adminUpiIdStmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'admin_upi_id' LIMIT 1");
$adminUpiIdStmt->execute();
$adminUpiId = $adminUpiIdStmt->fetchColumn() ?: 'vehicleforyou@upi';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Membership — Vehicle For You</title>
<link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
<style>
.membership-page { max-width: 1100px; margin: 0 auto; padding: 32px 20px 60px; }
.membership-hero {
  background: linear-gradient(135deg, #111827 0%, #1f2937 100%);
  border-radius: 20px; padding: 32px; color: #fff; margin-bottom: 28px;
  display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;
}
.membership-hero.is-active { background: linear-gradient(135deg, #92400e 0%, #d97706 55%, #f59e0b 100%); }
.membership-hero__badge { font-size: 12px; text-transform: uppercase; letter-spacing: 0.08em; opacity: .8; margin-bottom: 6px; }
.membership-hero__title { font-size: 26px; font-weight: 800; margin: 0 0 6px; }
.membership-hero__meta { opacity: .85; font-size: 14px; }
.membership-timer { display: flex; gap: 10px; }
.membership-timer__box { background: rgba(255,255,255,0.15); border-radius: 12px; padding: 10px 14px; text-align: center; min-width: 64px; }
.membership-timer__num { font-size: 22px; font-weight: 800; line-height: 1; }
.membership-timer__label { font-size: 10px; text-transform: uppercase; opacity: .8; margin-top: 4px; }

.plans-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px; margin-bottom: 36px; }
.plan-card { background: #fff; border: 1.5px solid #e2e8f0; border-radius: 16px; padding: 24px; display: flex; flex-direction: column; }
.plan-card--featured { border-color: #f59e0b; box-shadow: 0 8px 24px rgba(245,158,11,0.15); position: relative; }
.plan-card--featured::before {
  content: "BEST VALUE"; position: absolute; top: -12px; right: 20px; background: #f59e0b; color: #fff;
  font-size: 11px; font-weight: 800; padding: 4px 10px; border-radius: 999px; letter-spacing: 0.05em;
}
.plan-card__name { font-size: 18px; font-weight: 800; margin: 0 0 4px; }
.plan-card__price { font-size: 30px; font-weight: 800; color: #111827; margin: 8px 0 2px; }
.plan-card__price span { font-size: 13px; font-weight: 600; color: #64748b; }
.plan-card__desc { color: #64748b; font-size: 13.5px; line-height: 1.5; margin: 10px 0 20px; flex: 1; }
.plan-card__discount { display: inline-flex; align-items: center; gap: 6px; background: rgba(34,197,94,0.12); color: #16a34a; font-weight: 700; font-size: 12.5px; padding: 6px 10px; border-radius: 8px; margin-bottom: 14px; width: fit-content; }

.perks-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-bottom: 36px; }
.perk-card { background: #fff; border: 1.5px solid #e2e8f0; border-radius: 14px; padding: 18px; }
.perk-card--voucher { border-color: #f59e0b; background: linear-gradient(135deg, #fffbeb 0%, #fff 100%); }
.perk-card__type { font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: #f59e0b; margin-bottom: 6px; }
.perk-card__title { font-weight: 700; margin: 0 0 6px; }
.perk-card__desc { font-size: 13px; color: #64748b; line-height: 1.5; }
.perk-card__code { display: inline-block; margin-top: 10px; background: #111827; color: #fff; font-weight: 700; letter-spacing: 0.05em; padding: 6px 12px; border-radius: 8px; font-size: 13px; }

.membership-modal-overlay {
  position: fixed; inset: 0; background: rgba(15,23,42,0.6); display: none; align-items: center; justify-content: center; z-index: 999; padding: 20px;
}
.membership-modal-overlay.is-open { display: flex; }
.membership-modal { background: #fff; border-radius: 18px; padding: 26px; width: 100%; max-width: 420px; max-height: 90vh; overflow-y: auto; }
</style>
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
      <a href="profile.php" class="navbar__link">My Bookings</a>
      <a href="membership.php" class="navbar__link navbar__link--active">My Membership</a>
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

<div class="membership-page">

  <!-- Status hero -->
  <div class="membership-hero <?= $isActiveMember ? 'is-active' : '' ?>">
    <div>
      <div class="membership-hero__badge"><?= $isActiveMember ? 'Active Membership' : 'No Active Membership' ?></div>
      <?php if ($isActiveMember): ?>
        <div class="membership-hero__title"><i class="fa-solid fa-crown"></i> <?= htmlspecialchars($membership['plan_name']) ?></div>
        <div class="membership-hero__meta">
          Purchased <?= date('d M Y', strtotime($membership['purchased_at'])) ?> ·
          <?= (int) $membership['discount_pct'] ?>% off every rental
        </div>
      <?php elseif ($membership && $membership['payment_status'] !== 'paid'): ?>
        <div class="membership-hero__title">Membership Pending</div>
        <div class="membership-hero__meta">
          Your "<?= htmlspecialchars($membership['plan_name']) ?>" purchase is awaiting payment confirmation.
          <?= $membership['payment_method'] === 'UPI' ? 'We will verify your UPI transaction shortly.' : 'Pay cash when our team confirms.' ?>
        </div>
      <?php else: ?>
        <div class="membership-hero__title">Become a Member</div>
        <div class="membership-hero__meta">Unlock rental discounts, member-only vouchers and early fleet updates.</div>
      <?php endif; ?>
    </div>

    <?php if ($isActiveMember): ?>
    <div class="membership-timer" id="membershipTimer" data-expires="<?= htmlspecialchars($expiresAt->format('Y-m-d\TH:i:s')) ?>">
      <div class="membership-timer__box"><div class="membership-timer__num" id="timerDays">--</div><div class="membership-timer__label">Days</div></div>
      <div class="membership-timer__box"><div class="membership-timer__num" id="timerHours">--</div><div class="membership-timer__label">Hrs</div></div>
      <div class="membership-timer__box"><div class="membership-timer__num" id="timerMinutes">--</div><div class="membership-timer__label">Min</div></div>
      <div class="membership-timer__box"><div class="membership-timer__num" id="timerSeconds">--</div><div class="membership-timer__label">Sec</div></div>
    </div>
    <?php endif; ?>
  </div>

  <!-- Member-only perks -->
  <?php if ($isActiveMember): ?>
  <h2 class="profile-section-title">
    <i class="fa-solid fa-gift" style="color:var(--amber-dark);margin-right:8px"></i>
    Member Perks & Vouchers
  </h2>
  <?php if (empty($perks)): ?>
    <div class="empty-state" style="padding:24px 20px;margin-bottom:32px;">
      <p>No active vouchers right now — check back soon for member-exclusive offers!</p>
    </div>
  <?php else: ?>
  <div class="perks-grid">
    <?php foreach ($perks as $perk): ?>
    <div class="perk-card <?= $perk['perk_type'] === 'voucher' ? 'perk-card--voucher' : '' ?>">
      <div class="perk-card__type"><?= $perk['perk_type'] === 'voucher' ? '&#127917; Voucher' : '&#128226; Fleet Update' ?></div>
      <h3 class="perk-card__title"><?= htmlspecialchars($perk['title']) ?></h3>
      <p class="perk-card__desc"><?= nl2br(htmlspecialchars($perk['description'] ?? '')) ?></p>
      <?php if ($perk['perk_type'] === 'voucher' && $perk['coupon_code']): ?>
        <div class="perk-card__code"><?= htmlspecialchars($perk['coupon_code']) ?><?= $perk['discount_pct'] ? ' &middot; ' . (int)$perk['discount_pct'] . '% off' : '' ?></div>
      <?php endif; ?>
      <?php if ($perk['valid_until']): ?>
        <div style="font-size:11px;color:#94a3b8;margin-top:8px;">Valid until <?= date('d M Y', strtotime($perk['valid_until'])) ?></div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>

  <!-- Plans -->
  <h2 class="profile-section-title">
    <i class="fa-solid fa-star" style="color:var(--amber-dark);margin-right:8px"></i>
    <?= $isActiveMember ? 'Membership Plans' : 'Choose a Membership Plan' ?>
  </h2>

  <?php if ($isActiveMember): ?>
    <p style="color:#64748b;margin:-10px 0 20px;font-size:13.5px;">You already have an active membership. A new plan can be purchased once your current one expires.</p>
  <?php endif; ?>

  <div class="plans-grid">
    <?php foreach ($plans as $i => $plan): ?>
    <div class="plan-card <?= $i === count($plans) - 1 ? 'plan-card--featured' : '' ?>">
      <div class="plan-card__name"><?= htmlspecialchars($plan['name']) ?></div>
      <div class="plan-card__price">&#8377;<?= number_format($plan['price'], 0) ?> <span>/ <?= (int) $plan['duration_days'] ?> days</span></div>
      <div class="plan-card__discount"><i class="fa-solid fa-tag"></i> <?= (int) $plan['discount_pct'] ?>% off every rental</div>
      <p class="plan-card__desc"><?= htmlspecialchars($plan['description']) ?></p>
      <button class="btn-primary btn-buy-membership" data-plan-id="<?= $plan['id'] ?>" data-plan-name="<?= htmlspecialchars($plan['name']) ?>" data-price="<?= $plan['price'] ?>" <?= $isActiveMember ? 'disabled style="opacity:.5;cursor:not-allowed;"' : '' ?>>
        <i class="fa-solid fa-bolt"></i> <?= $isActiveMember ? 'Already a Member' : 'Buy Now' ?>
      </button>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Purchase history -->
  <?php if (!empty($history)): ?>
  <h2 class="profile-section-title">
    <i class="fa-solid fa-receipt" style="color:var(--amber-dark);margin-right:8px"></i>
    Membership History
  </h2>
  <div class="rental-table-wrap">
    <table class="rental-table">
      <thead>
        <tr><th>Plan</th><th>Purchased</th><th>Expires</th><th>Payment</th><th>Status</th></tr>
      </thead>
      <tbody>
        <?php foreach ($history as $h): ?>
        <tr>
          <td><?= htmlspecialchars($h['plan_name']) ?></td>
          <td><?= date('d M Y', strtotime($h['purchased_at'])) ?></td>
          <td><?= date('d M Y', strtotime($h['expires_at'])) ?></td>
          <td><?= $h['payment_method'] === 'UPI' ? '&#128241; UPI' : '&#128181; COD' ?></td>
          <td>
            <?php if ($h['payment_status'] === 'paid'): ?>
              <span class="status-badge status-completed">Paid</span>
            <?php elseif ($h['payment_status'] === 'pending_verification'): ?>
              <span class="status-badge status-pending">Awaiting verification</span>
            <?php else: ?>
              <span class="status-badge status-pending">Unpaid</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

</div>

<!-- Purchase modal -->
<div class="membership-modal-overlay" id="membershipModalOverlay">
  <div class="membership-modal">
    <h3 id="membershipModalTitle" style="margin:0 0 4px;">Buy Membership</h3>
    <p id="membershipModalPrice" style="color:#64748b;margin:0 0 18px;font-size:14px;"></p>

    <label style="display:block;font-weight:700;font-size:13px;margin-bottom:8px;">Payment Method</label>
    <div style="display:flex;gap:10px;margin-bottom:14px;">
      <label style="flex:1;display:flex;align-items:center;gap:8px;border:1.5px solid #e2e8f0;border-radius:10px;padding:10px 12px;cursor:pointer;">
        <input type="radio" name="mPaymentMethod" id="mPayCOD" value="COD">
        <span><i class="fa-solid fa-money-bill-wave"></i> Cash</span>
      </label>
      <label style="flex:1;display:flex;align-items:center;gap:8px;border:1.5px solid #e2e8f0;border-radius:10px;padding:10px 12px;cursor:pointer;">
        <input type="radio" name="mPaymentMethod" id="mPayUPI" value="UPI" checked>
        <span><i class="fa-solid fa-mobile-screen-button"></i> UPI</span>
      </label>
    </div>

    <div id="mUpiPayBox" style="padding:12px;background:#f8fafc;border-radius:10px;margin-bottom:14px;">
      <p style="margin:0 0 8px;font-size:13px;">Pay to this UPI ID, then enter your transaction ID:</p>
      <div style="display:flex;align-items:center;gap:8px;background:#fff;border:1px dashed #cbd5e1;border-radius:8px;padding:8px 10px;margin-bottom:10px;">
        <i class="fa-solid fa-qrcode"></i>
        <code style="font-weight:700;"><?= htmlspecialchars($adminUpiId) ?></code>
      </div>
      <input type="text" id="mTransactionId" class="form-control" placeholder="UPI Transaction / Reference ID" autocomplete="off">
      <div id="mUpiTxnError" style="color:#dc2626;font-size:12px;margin-top:6px;display:none;"></div>
    </div>

    <div style="display:flex;gap:10px;">
      <button class="btn-secondary" id="mModalCancel" style="flex:1;">Cancel</button>
      <button class="btn-primary" id="mModalConfirm" style="flex:1;"><i class="fa-solid fa-check"></i> Confirm Purchase</button>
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
</script>
<script src="assets/js/membership.js"></script>
</body>
</html>
