<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/VehicleFactory.php';
require_once __DIR__ . '/includes/Csrf.php';

$pdo    = getDbConnection();
$userId = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$stmt->execute(['id' => $userId]);
$user = $stmt->fetch();
if (!$user) { session_destroy(); header('Location: login.php'); exit; }

$wStmt = $pdo->prepare(
    "SELECT v.* FROM wishlists w
     JOIN vehicles v ON v.id = w.vehicle_id
     WHERE w.user_id = :uid
     ORDER BY w.created_at DESC"
);
$wStmt->execute(['uid' => $userId]);
$rows = $wStmt->fetchAll();
$vehicles = array_map(fn($row) => VehicleFactory::createFromRow($row), $rows);

// Currently-rented check (same real-time availability logic as the homepage)
$currentlyRentedIds = [];
if (!empty($rows)) {
    $ids = array_column($rows, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $activeStmt = $pdo->prepare(
        "SELECT DISTINCT vehicle_id FROM rentals
         WHERE vehicle_id IN ($placeholders) AND status = 'confirmed'
           AND pickup_datetime <= NOW() AND return_datetime >= NOW()"
    );
    $activeStmt->execute($ids);
    $currentlyRentedIds = array_map('intval', $activeStmt->fetchAll(PDO::FETCH_COLUMN));
}

// Ratings for these vehicles
$ratingsByVehicle = [];
if (!empty($rows)) {
    $ids = array_column($rows, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $rStmt = $pdo->prepare(
        "SELECT vehicle_id, ROUND(AVG(rating),1) AS avg_rating, COUNT(*) AS review_count
         FROM reviews WHERE vehicle_id IN ($placeholders) GROUP BY vehicle_id"
    );
    $rStmt->execute($ids);
    foreach ($rStmt->fetchAll() as $r) { $ratingsByVehicle[(int) $r['vehicle_id']] = $r; }
}

$typeEmojis = ['Car' => '🚗', 'Bike' => '🏍️', 'Truck' => '🚚', 'Bus' => '🚌'];
$avatar = strtoupper(substr($user['name'], 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?= htmlspecialchars(Csrf::token()) ?>">
<title>My Wishlist — Vehicle For You</title>
<link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
<style>
.wishlist-page { max-width: 1200px; margin: 0 auto; padding: 32px 20px 60px; }
.wishlist-page h1 { font-size: 28px; font-weight: 800; margin-bottom: 4px; }
.wishlist-page .sub { color: #64748b; margin-bottom: 28px; }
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
      <a href="membership.php" class="navbar__link">My Membership</a>
      <a href="wishlist.php" class="navbar__link navbar__link--active">Wishlist</a>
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

<div class="wishlist-page">
  <h1><i class="fa-solid fa-heart" style="color:#ef4444;"></i> My Wishlist</h1>
  <p class="sub"><?= count($vehicles) ?> saved vehicle<?= count($vehicles) === 1 ? '' : 's' ?></p>

  <?php if (empty($vehicles)): ?>
    <div class="empty-state">
      <i class="fa-solid fa-heart-crack"></i>
      <h3>Your wishlist is empty</h3>
      <p>Tap the heart icon on any vehicle to save it here for later.</p>
      <a href="index.php" class="btn-primary" style="text-decoration:none;display:inline-flex;align-items:center;gap:8px;margin-top:16px;">
        <i class="fa-solid fa-car-side"></i> Browse Fleet
      </a>
    </div>
  <?php else: ?>
    <div class="vehicle-grid" id="vehicleGrid">
      <?php foreach ($vehicles as $v):
        $tier = $v->getTier();
        $image = $v->getImagePath();
        $isCurrentlyRented = in_array($v->getId(), $currentlyRentedIds, true);
        $avail = $v->isAvailable() && !$isCurrentlyRented;
        ?>
        <article class="vcard" data-id="<?= $v->getId() ?>" data-available="<?= $avail ? '1' : '0' ?>">
          <div class="vcard__image-wrap">
            <?php if ($image && file_exists(__DIR__ . '/' . $image)): ?>
              <img src="<?= htmlspecialchars($image) ?>"
                alt="<?= htmlspecialchars($v->getBrand() . ' ' . $v->getModel()) ?>" loading="lazy">
            <?php else: ?>
              <div class="vcard__image-placeholder"><?= $typeEmojis[$v->getType()] ?? '🚗' ?></div>
            <?php endif; ?>
            <span class="vcard__badge vcard__badge--<?= strtolower($tier) ?>">
              <?php $tierIcon = ['Silver' => 'fa-shield-halved', 'Gold' => 'fa-star', 'Premium' => 'fa-crown']; ?>
              <i class="fa-solid <?= $tierIcon[$tier] ?>"></i> <?= $tier ?>
            </span>
            <span class="vcard__avail-dot <?= $avail ? '' : 'vcard__avail-dot--no' ?>"
              title="<?= $avail ? 'Available' : 'Unavailable' ?>"></span>
            <button type="button" class="btn-wishlist" data-vehicle-id="<?= $v->getId() ?>" title="Remove from wishlist"
              style="position:absolute;top:34px;right:10px;width:34px;height:34px;border-radius:50%;background:rgba(255,255,255,0.92);border:none;display:flex;align-items:center;justify-content:center;cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,0.15);z-index:2;">
              <i class="fa-solid fa-heart" style="color:#ef4444;font-size:15px;"></i>
            </button>
          </div>

          <div class="vcard__body">
            <div class="vcard__type"><?= htmlspecialchars($v->getType()) ?></div>
            <h3 class="vcard__name"><?= htmlspecialchars($v->getBrand() . ' ' . $v->getModel()) ?></h3>
            <?php $ratingData = $ratingsByVehicle[$v->getId()] ?? null; ?>
            <?php if ($ratingData): ?>
              <div style="display:flex;align-items:center;gap:5px;font-size:12.5px;color:#64748b;margin-bottom:4px;">
                <span style="color:#f59e0b;"><i class="fa-solid fa-star"></i> <?= $ratingData['avg_rating'] ?></span>
                <span>(<?= $ratingData['review_count'] ?> review<?= $ratingData['review_count'] == 1 ? '' : 's' ?>)</span>
              </div>
            <?php endif; ?>
            <span class="vcard__plate"><?= htmlspecialchars($v->getRegNumber()) ?></span>
            <div class="vcard__location"><i class="fa-solid fa-location-dot"></i> <?= htmlspecialchars($v->getLocation()) ?></div>
            <?php if ($v->getDescription()): ?><p class="vcard__desc"><?= htmlspecialchars($v->getDescription()) ?></p><?php endif; ?>

            <div class="vcard__footer">
              <div class="vcard__price">₹<?= number_format($v->rentPerDay(), 0) ?><span>/ day</span></div>
              <?php if ($avail): ?>
                <a href="index.php#vehicle-<?= $v->getId() ?>" class="vcard__btn" style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;">
                  Book <i class="fa-solid fa-arrow-right"></i>
                </a>
              <?php else: ?>
                <button class="vcard__btn vcard__btn--disabled" disabled><?= $isCurrentlyRented ? 'Currently Rented' : 'Unavailable' ?></button>
              <?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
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

document.querySelectorAll('.btn-wishlist').forEach(btn => {
  btn.addEventListener('click', () => {
    fetch('ajax/wishlist.php', {
      method: 'POST',
      body: new URLSearchParams({
        vehicle_id: btn.dataset.vehicleId,
        csrf_token: document.querySelector('meta[name="csrf-token"]').content
      }),
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
    })
      .then(r => r.json())
      .then(() => window.location.reload())
      .catch(() => window.location.reload());
  });
});
</script>
</body>
</html>
