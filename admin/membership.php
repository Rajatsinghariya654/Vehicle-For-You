<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../includes/admin_auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/Csrf.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') Csrf::verify();

$pdo = getDbConnection();

// ---- Confirm a membership payment (COD deposit / UPI verified) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_membership_payment') {
    $id = filter_input(INPUT_POST, 'membership_id', FILTER_VALIDATE_INT);
    if ($id) {
        $mStmt = $pdo->prepare(
            "SELECT m.*, p.name AS plan_name, u.name AS user_name
             FROM memberships m
             JOIN membership_plans p ON p.id = m.plan_id
             JOIN users u ON u.id = m.user_id
             WHERE m.id = :id LIMIT 1"
        );
        $mStmt->execute(['id' => $id]);
        $membership = $mStmt->fetch();

        if ($membership && $membership['payment_status'] !== 'paid') {
            $stmt = $pdo->prepare(
                "UPDATE memberships
                 SET payment_status = 'paid', payment_confirmed_at = :now, payment_confirmed_by = :by
                 WHERE id = :id"
            );
            $stmt->execute([
                'now' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
                'by'  => $_SESSION['admin_user'] ?? 'admin',
                'id'  => $id,
            ]);

            $userNote = $pdo->prepare(
                "INSERT INTO user_notifications (user_id, type, title, message, membership_id)
                 VALUES (:uid, 'payment_confirmed', 'Membership activated!', :message, :mid)"
            );
            $userNote->execute([
                'uid'     => $membership['user_id'],
                'message' => sprintf(
                    'Your %s payment for the "%s" membership has been confirmed. Purchased on %s, valid until %s. Enjoy your member discounts!',
                    $membership['payment_method'],
                    $membership['plan_name'],
                    date('d M Y', strtotime($membership['purchased_at'])),
                    date('d M Y', strtotime($membership['expires_at']))
                ),
                'mid'     => $id,
            ]);

            try {
                require_once __DIR__ . '/../includes/Mailer.php';
                $uStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :id');
                $uStmt->execute(['id' => $membership['user_id']]);
                $emailUser = $uStmt->fetch();
                if ($emailUser) {
                    $body = sprintf(
                        '<p>Hi %s,</p><p>Your <strong>%s</strong> membership is now active! It\'s valid until <strong>%s</strong>.</p><p>Enjoy discounted rentals and member-exclusive vouchers on every booking.</p>',
                        htmlspecialchars($emailUser['name']),
                        htmlspecialchars($membership['plan_name']),
                        date('d M Y', strtotime($membership['expires_at']))
                    );
                    Mailer::send($emailUser['email'], $emailUser['name'], 'Membership Activated! — Vehicle For You', Mailer::wrap('Membership Activated 🎉', $body));
                }
            } catch (Throwable $e) {
                // Email is best-effort only.
            }
        }
    }
    header('Location: membership.php');
    exit;
}

// ---- Add a new member perk (voucher or fleet update) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_perk') {
    $perkType    = ($_POST['perk_type'] ?? 'update') === 'voucher' ? 'voucher' : 'update';
    $title       = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $couponCode  = trim($_POST['coupon_code'] ?? '');
    $discountPct = filter_input(INPUT_POST, 'discount_pct', FILTER_VALIDATE_INT);
    $validUntil  = trim($_POST['valid_until'] ?? '');

    if ($title !== '') {
        $stmt = $pdo->prepare(
            "INSERT INTO member_perks (perk_type, title, description, coupon_code, discount_pct, valid_until)
             VALUES (:type, :title, :desc, :code, :disc, :valid)"
        );
        $stmt->execute([
            'type'  => $perkType,
            'title' => $title,
            'desc'  => $description !== '' ? $description : null,
            'code'  => ($perkType === 'voucher' && $couponCode !== '') ? $couponCode : null,
            'disc'  => ($perkType === 'voucher' && $discountPct) ? $discountPct : null,
            'valid' => $validUntil !== '' ? $validUntil : null,
        ]);
    }
    header('Location: membership.php');
    exit;
}

// ---- Toggle / delete a perk ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_perk') {
    $id = filter_input(INPUT_POST, 'perk_id', FILTER_VALIDATE_INT);
    if ($id) {
        $pdo->prepare("UPDATE member_perks SET is_active = NOT is_active WHERE id = :id")->execute(['id' => $id]);
    }
    header('Location: membership.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_perk') {
    $id = filter_input(INPUT_POST, 'perk_id', FILTER_VALIDATE_INT);
    if ($id) {
        $pdo->prepare("DELETE FROM member_perks WHERE id = :id")->execute(['id' => $id]);
    }
    header('Location: membership.php');
    exit;
}

// ---- Data for display ----
$memberships = $pdo->query(
    "SELECT m.*, p.name AS plan_name, p.discount_pct, u.name AS user_name, u.email AS user_email
     FROM memberships m
     JOIN membership_plans p ON p.id = m.plan_id
     JOIN users u ON u.id = m.user_id
     ORDER BY m.purchased_at DESC"
)->fetchAll();

$perks = $pdo->query("SELECT * FROM member_perks ORDER BY created_at DESC")->fetchAll();

$activeMembers = $pdo->query(
    "SELECT COUNT(*) FROM memberships WHERE payment_status='paid' AND expires_at > NOW()"
)->fetchColumn();
$membershipRevenue = $pdo->query(
    "SELECT COALESCE(SUM(p.price),0) FROM memberships m JOIN membership_plans p ON p.id = m.plan_id WHERE m.payment_status='paid'"
)->fetchColumn();
$pendingMemberships = $pdo->query(
    "SELECT COUNT(*) FROM memberships WHERE payment_status != 'paid'"
)->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Membership — Admin · Vehicle For You</title>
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
        <h1>Membership</h1>
        <a href="export_csv.php?type=memberships" class="btn btn--ghost btn--sm" style="margin-left:12px;">
          <i class="fa-solid fa-file-csv"></i> Export CSV
        </a>
      </div>
    </div>

    <div class="admin-content">

      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:18px;margin-bottom:24px;">
        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--green"><i class="fa-solid fa-crown"></i></div>
          <div>
            <div class="stat-card__val"><?= $activeMembers ?></div>
            <div class="stat-card__label">Active Members</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--orange"><i class="fa-solid fa-indian-rupee-sign"></i></div>
          <div>
            <div class="stat-card__val">₹<?= number_format($membershipRevenue, 0) ?></div>
            <div class="stat-card__label">Membership Revenue (confirmed)</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-card__icon stat-card__icon--amber"><i class="fa-solid fa-clock"></i></div>
          <div>
            <div class="stat-card__val"><?= $pendingMemberships ?></div>
            <div class="stat-card__label">Awaiting Payment Confirmation</div>
          </div>
        </div>
      </div>

      <!-- Membership purchases -->
      <div class="panel" style="margin-bottom:24px;">
        <div class="panel__header">
          <span class="panel__title">Membership Purchases (<?= count($memberships) ?>)</span>
        </div>
        <div class="panel__body" style="overflow-x:auto;">
          <table class="admin-table">
            <thead>
              <tr>
                <th>User</th><th>Plan</th><th>Purchased</th><th>Expires</th><th>Payment</th><th>Status</th><th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($memberships)): ?>
              <tr class="empty-row"><td colspan="7"><i class="fa-solid fa-crown"></i> No memberships purchased yet</td></tr>
              <?php else: foreach ($memberships as $m): ?>
              <tr>
                <td class="fw-bold"><?= htmlspecialchars($m['user_name']) ?><div class="text-muted" style="font-size:12px;"><?= htmlspecialchars($m['user_email']) ?></div></td>
                <td><?= htmlspecialchars($m['plan_name']) ?> <span class="text-muted">(<?= (int)$m['discount_pct'] ?>%)</span></td>
                <td class="text-muted" style="font-size:13px;"><?= date('d M Y', strtotime($m['purchased_at'])) ?></td>
                <td class="text-muted" style="font-size:13px;"><?= date('d M Y', strtotime($m['expires_at'])) ?></td>
                <td style="white-space:nowrap;">
                  <span class="badge" style="background:<?= $m['payment_method']==='UPI' ? 'rgba(99,102,241,0.15);color:#6366f1' : 'rgba(107,114,128,0.15);color:#6b7280' ?>;">
                    <?= $m['payment_method'] === 'UPI' ? '📱 UPI' : '💵 COD' ?>
                  </span>
                  <?php if ($m['payment_method'] === 'UPI' && !empty($m['transaction_id'])): ?>
                    <div style="font-size:11px;color:var(--a-muted);margin-top:3px;">Txn: <?= htmlspecialchars($m['transaction_id']) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($m['payment_status'] === 'paid'): ?>
                    <span class="status-badge status-completed">Paid</span>
                  <?php elseif ($m['payment_status'] === 'pending_verification'): ?>
                    <span class="status-badge status-pending">Awaiting verification</span>
                  <?php else: ?>
                    <span class="status-badge status-pending">Unpaid</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($m['payment_status'] !== 'paid'): ?>
                  <form method="post" style="margin:0;"><?= Csrf::field() ?>
                    <input type="hidden" name="action" value="confirm_membership_payment">
                    <input type="hidden" name="membership_id" value="<?= $m['id'] ?>">
                    <button type="submit" class="btn btn--primary btn--sm"
                      onclick="return confirm('<?= $m['payment_method'] === 'UPI' ? 'Confirm you have verified this UPI transaction?' : 'Confirm the customer has deposited the cash?' ?>')">
                      <i class="fa-solid fa-check"></i> <?= $m['payment_method'] === 'UPI' ? 'Verify' : 'Confirm Cash' ?>
                    </button>
                  </form>
                  <?php else: ?>
                  <span class="text-muted" style="font-size:12px;">—</span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Member perks management -->
      <div class="panel" style="margin-bottom:24px;">
        <div class="panel__header">
          <span class="panel__title">Add Member Perk (Vouchers &amp; Fleet Updates)</span>
        </div>
        <div class="panel__body">
          <form method="post" style="display:grid;grid-template-columns:repeat(2,1fr);gap:14px;"><?= Csrf::field() ?>
            <input type="hidden" name="action" value="add_perk">
            <div>
              <label class="form-label">Type</label>
              <select name="perk_type" class="form-control" id="perkTypeSelect">
                <option value="update">Fleet Update</option>
                <option value="voucher">Discount Voucher</option>
              </select>
            </div>
            <div>
              <label class="form-label">Title</label>
              <input type="text" name="title" class="form-control" required placeholder="e.g. New SUVs added in Jaipur!">
            </div>
            <div style="grid-column:1 / -1;">
              <label class="form-label">Description</label>
              <textarea name="description" class="form-control" rows="2" placeholder="Details shown to members…"></textarea>
            </div>
            <div id="voucherFieldCode">
              <label class="form-label">Coupon Code (voucher only)</label>
              <input type="text" name="coupon_code" class="form-control" placeholder="e.g. MEMBER15">
            </div>
            <div id="voucherFieldDiscount">
              <label class="form-label">Discount % (voucher only)</label>
              <input type="number" name="discount_pct" class="form-control" min="1" max="100" placeholder="e.g. 15">
            </div>
            <div>
              <label class="form-label">Valid Until (optional)</label>
              <input type="date" name="valid_until" class="form-control">
            </div>
            <div style="display:flex;align-items:flex-end;">
              <button type="submit" class="btn btn--primary"><i class="fa-solid fa-plus"></i> Add Perk</button>
            </div>
          </form>
        </div>
      </div>

      <div class="panel">
        <div class="panel__header">
          <span class="panel__title">Existing Perks (<?= count($perks) ?>)</span>
        </div>
        <div class="panel__body" style="overflow-x:auto;">
          <table class="admin-table">
            <thead>
              <tr><th>Type</th><th>Title</th><th>Code</th><th>Discount</th><th>Valid Until</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody>
              <?php if (empty($perks)): ?>
              <tr class="empty-row"><td colspan="7"><i class="fa-solid fa-gift"></i> No perks added yet</td></tr>
              <?php else: foreach ($perks as $p): ?>
              <tr>
                <td><?= $p['perk_type'] === 'voucher' ? '🎟 Voucher' : '📢 Update' ?></td>
                <td class="fw-bold"><?= htmlspecialchars($p['title']) ?></td>
                <td><?= $p['coupon_code'] ? htmlspecialchars($p['coupon_code']) : '<span class="text-muted">—</span>' ?></td>
                <td><?= $p['discount_pct'] ? (int)$p['discount_pct'].'%' : '<span class="text-muted">—</span>' ?></td>
                <td class="text-muted" style="font-size:13px;"><?= $p['valid_until'] ? date('d M Y', strtotime($p['valid_until'])) : 'No expiry' ?></td>
                <td>
                  <?php if ($p['is_active']): ?>
                    <span class="status-badge status-completed">Active</span>
                  <?php else: ?>
                    <span class="status-badge status-pending">Inactive</span>
                  <?php endif; ?>
                </td>
                <td style="white-space:nowrap;">
                  <form method="post" style="display:inline;"><?= Csrf::field() ?>
                    <input type="hidden" name="action" value="toggle_perk">
                    <input type="hidden" name="perk_id" value="<?= $p['id'] ?>">
                    <button type="submit" class="btn btn--ghost btn--sm" title="Toggle active"><i class="fa-solid fa-power-off"></i></button>
                  </form>
                  <form method="post" style="display:inline;"><?= Csrf::field() ?>
                    <input type="hidden" name="action" value="delete_perk">
                    <input type="hidden" name="perk_id" value="<?= $p['id'] ?>">
                    <button type="submit" class="btn btn--ghost btn--sm" style="color:var(--a-danger);" title="Delete" onclick="return confirm('Delete this perk?')"><i class="fa-solid fa-trash"></i></button>
                  </form>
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

// Show/hide voucher-only fields based on perk type
const perkTypeSelect = document.getElementById('perkTypeSelect');
const voucherFieldCode = document.getElementById('voucherFieldCode');
const voucherFieldDiscount = document.getElementById('voucherFieldDiscount');
function toggleVoucherFields() {
  const isVoucher = perkTypeSelect.value === 'voucher';
  voucherFieldCode.style.display = isVoucher ? '' : 'none';
  voucherFieldDiscount.style.display = isVoucher ? '' : 'none';
}
perkTypeSelect?.addEventListener('change', toggleVoucherFields);
toggleVoucherFields();
</script>
</body>
</html>
