<?php
if (session_status() === PHP_SESSION_NONE)
  session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/VehicleFactory.php';

$typeFilter = $_GET['type'] ?? 'All';
$tierFilter = $_GET['tier'] ?? 'All';
$searchFilter = trim($_GET['search'] ?? '');

$allowedTypes = ['All', 'Car', 'Bike', 'Truck', 'Bus'];
$allowedTiers = ['All', 'Silver', 'Gold', 'Premium'];
if (!in_array($typeFilter, $allowedTypes, true))
  $typeFilter = 'All';
if (!in_array($tierFilter, $allowedTiers, true))
  $tierFilter = 'All';

$sql = "SELECT * FROM vehicles WHERE 1=1";
$params = [];

if ($typeFilter !== 'All') {
  $sql .= " AND vehicle_type = :type";
  $params['type'] = $typeFilter;
}
if ($tierFilter !== 'All') {
  $sql .= " AND tier = :tier";
  $params['tier'] = $tierFilter;
}
if ($searchFilter !== '') {
  $sql .= " AND (brand LIKE :search OR model LIKE :search OR location LIKE :search)";
  $params['search'] = '%' . $searchFilter . '%';
}
$sql .= " ORDER BY FIELD(vehicle_type,'Car','Bike','Truck','Bus'), base_rate ASC";

$pdo = getDbConnection();

// ---- Pagination ----
$perPage = 12;
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1;
if ($page < 1) $page = 1;

// Strip the ORDER BY clause for the count query
$countSql = preg_replace('/ORDER BY.*$/', '', str_replace('SELECT *', 'SELECT COUNT(*)', $sql));
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalVehicles = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalVehicles / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

$sql .= " LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue(':' . $key, $value);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$vehicles = array_map(fn($row) => VehicleFactory::createFromRow($row), $rows);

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
$adminUpiId   = getSettingValue($pdo, 'admin_upi_id', 'vehicleforyou@upi');
$adminUpiName = getSettingValue($pdo, 'admin_upi_name', 'Vehicle For You');

$isLoggedIn = !empty($_SESSION['user_id']);
$userName = $_SESSION['user_name'] ?? '';

// Vehicles currently out on an active rental right now (pickup has started,
// return hasn't happened yet) — these are automatically treated as
// unavailable, regardless of the admin's manual is_available flag.
$currentlyRentedIds = [];
if (!empty($rows)) {
    $ids = array_column($rows, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $activeStmt = $pdo->prepare(
        "SELECT DISTINCT vehicle_id FROM rentals
         WHERE vehicle_id IN ($placeholders)
           AND status = 'confirmed'
           AND pickup_datetime <= NOW()
           AND return_datetime >= NOW()"
    );
    $activeStmt->execute($ids);
    $currentlyRentedIds = array_map('intval', $activeStmt->fetchAll(PDO::FETCH_COLUMN));
}

// Ratings summary (avg + count) for the vehicles on this page
$ratingsByVehicle = [];
if (!empty($rows)) {
    $ids = array_column($rows, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $rStmt = $pdo->prepare(
        "SELECT vehicle_id, ROUND(AVG(rating),1) AS avg_rating, COUNT(*) AS review_count
         FROM reviews WHERE vehicle_id IN ($placeholders) GROUP BY vehicle_id"
    );
    $rStmt->execute($ids);
    foreach ($rStmt->fetchAll() as $r) {
        $ratingsByVehicle[(int) $r['vehicle_id']] = $r;
    }
}

// This user's wishlisted vehicle IDs (for the heart icon state)
$wishlistedIds = [];
if ($isLoggedIn) {
    $wStmt = $pdo->prepare("SELECT vehicle_id FROM wishlists WHERE user_id = :uid");
    $wStmt->execute(['uid' => $_SESSION['user_id']]);
    $wishlistedIds = array_map('intval', $wStmt->fetchAll(PDO::FETCH_COLUMN));
}

// Gallery images (additional photos) for vehicles on this page
$galleryByVehicle = [];
if (!empty($rows)) {
    $ids = array_column($rows, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $gStmt = $pdo->prepare(
        "SELECT vehicle_id, image_path FROM vehicle_images WHERE vehicle_id IN ($placeholders) ORDER BY sort_order ASC"
    );
    $gStmt->execute($ids);
    foreach ($gStmt->fetchAll() as $g) {
        $galleryByVehicle[(int) $g['vehicle_id']][] = $g['image_path'];
    }
}

$heroSlides = [
  [
    'title' => 'Drive with',
    'highlight' => 'total comfort.',
    'sub' => 'Pick a premium car, bike, truck, or bus for scenic city drives, desert trips, and weekend escapes.',
    'image' => 'assets/images/hero/images1.jpg',
    'alt' => 'Premium road trip car at sunset',
  ],
  [
    'title' => 'Go farther',
    'highlight' => 'without stress.',
    'sub' => 'For mountain drives, offbeat routes, and long-distance journeys, choose vehicles built for comfort and control.',
    'image' => 'assets/images/hero/images2.jpg',
    'alt' => 'Adventure road with rugged vehicle',
  ],
  [
    'title' => 'Move people',
    'highlight' => 'with ease.',
    'sub' => 'From small city runs to group travel and cargo support, our fleet covers everyday transport and business needs.',
    'image' => 'assets/images/hero/images3.jpg',
    'alt' => 'City travel bus at night',
  ],
  [
    'title' => 'Explore Rajasthan',
    'highlight' => 'your way.',
    'sub' => 'Rent bikes and SUVs built for desert highways, fort-city streets, and every unplanned detour along the way.',
    'image' => 'assets/images/hero/images4.jpg',
    'alt' => 'SUV parked near desert dunes at golden hour',
  ],
  [
    'title' => 'Book in minutes,',
    'highlight' => 'drive in hours.',
    'sub' => 'Simple pricing, instant confirmation, and a fleet ready near you — no paperwork hassle, no waiting around.',
    'image' => 'assets/images/hero/images5.jpg',
    'alt' => 'Person picking up rental car keys',
  ],
  [
    'title' => 'Built for business,',
    'highlight' => 'ready for you.',
    'sub' => 'Trucks and vans for deliveries, staff transport, and moving jobs — reliable vehicles when your work can\'t wait.',
    'image' => 'assets/images/hero/images6.jpg',
    'alt' => 'Delivery truck loaded on a highway',
  ],
];

$typeEmojis = ['Car' => '🚗', 'Bike' => '🏍️', 'Truck' => '🚚', 'Bus' => '🚌'];
$typePlaceholder = ['Car' => 'fa-car-side', 'Bike' => 'fa-motorcycle', 'Truck' => 'fa-truck', 'Bus' => 'fa-bus'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?php require_once __DIR__ . '/includes/Csrf.php'; echo htmlspecialchars(Csrf::token()); ?>">
  <title>Vehicle For You — Rent Cars, Bikes & More in Rajasthan</title>
<link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
  <meta name="description"
    content="Rent premium cars, bikes, trucks and buses across Rajasthan. Best prices, instant booking, member discounts. Vehicle For You — Drive Your Dream.">
  <meta property="og:title" content="Vehicle For You — Rent Cars, Bikes & More in Rajasthan">
  <meta property="og:description" content="Rent premium cars, bikes, trucks and buses across Rajasthan. Best prices, instant booking, member discounts.">
  <meta property="og:type" content="website">
  <meta property="og:image" content="assets/images/logo-512.png">
  <meta name="twitter:card" content="summary">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="assets/css/style.css?v=4">
</head>

<body>

  <?php require_once __DIR__ . '/includes/login_notice.php'; ?>

  <!-- ===================== NAVBAR ===================== -->
  <nav class="navbar" role="navigation" aria-label="Main navigation">
    <div class="navbar__inner">
      <a href="/" class="navbar__logo">
        <div class="navbar__logo-icon"><img src="assets/images/logo.png" alt="Vehicle For You" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;"></div>
        <div class="navbar__logo-text">Vehicle <span>For You</span></div>
      </a>

      <div class="navbar__links" id="navLinks">
        <a href="index.php" class="navbar__link navbar__link--active">Fleet</a>
        <?php if ($isLoggedIn): ?>
          <a href="profile.php" class="navbar__link">My Bookings</a>
          <a href="membership.php" class="navbar__link">My Membership</a>
          <a href="wishlist.php" class="navbar__link">Wishlist</a>
          <a href="contact.php" class="navbar__link">Contact Us</a>
        <?php endif; ?>
      </div>

      <div style="display:flex;align-items:center;gap:12px;">
        <?php if ($isLoggedIn): ?>
          <div class="navbar__user">
            <div class="navbar__user-avatar" id="userMenuTrigger" title="<?= htmlspecialchars($userName) ?>"
              style="<?= !empty($_SESSION['user_avatar']) ? 'padding:0;overflow:hidden;' : '' ?>">
              <?php if (!empty($_SESSION['user_avatar'])): ?>
                <img src="<?= htmlspecialchars($_SESSION['user_avatar']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%;">
              <?php else: ?>
                <?= strtoupper(substr($userName, 0, 1)) ?>
              <?php endif; ?>
            </div>
            <span class="navbar__user-name"><?= htmlspecialchars(explode(' ', $userName)[0]) ?></span>
          </div>
          <a href="#" class="navbar__link" id="logoutBtn" style="color:rgba(255,255,255,0.5);font-size:13px;">
            <i class="fa-solid fa-right-from-bracket"></i>
          </a>
        <?php else: ?>
          <a href="login.php" class="navbar__link">Login</a>
          <a href="register.php" class="navbar__cta">Sign Up Free</a>
        <?php endif; ?>
        <button class="navbar__toggle" id="navToggle" aria-label="Menu">
          <i class="fa-solid fa-bars"></i>
        </button>
      </div>
    </div>
  </nav>

  <!-- ===================== HERO ===================== -->
  <section class="hero" aria-label="Hero banner" id="heroSection">
    <div class="hero__slides" id="heroSlider">
      <?php foreach ($heroSlides as $index => $slide): ?>
        <div class="hero__slide <?= $index === 0 ? 'is-active' : '' ?>" data-slide-index="<?= $index ?>"
          aria-hidden="<?= $index === 0 ? 'false' : 'true' ?>">
          <img class="hero__slide-img" src="<?= htmlspecialchars($slide['image']) ?>"
            alt="<?= htmlspecialchars($slide['alt'] ?? $slide['title']) ?>" <?= $index === 0 ? '' : 'loading="lazy"' ?>>
          <div class="hero__slide-overlay"></div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="hero__grid-lines" aria-hidden="true"></div>

    <div class="hero__inner">
      <div class="hero__content">
        <?php foreach ($heroSlides as $index => $slide): ?>
          <div class="hero__copy <?= $index === 0 ? 'is-active' : '' ?>" data-copy-index="<?= $index ?>">
            <h1 class="hero__title">
              <?= htmlspecialchars($slide['title']) ?><br>
              <span class="highlight"><?= htmlspecialchars($slide['highlight']) ?></span>
            </h1>
            <p class="hero__sub"><?= htmlspecialchars($slide['sub']) ?></p>
          </div>
        <?php endforeach; ?>

        <div class="hero__controls">
          <button type="button" class="hero__control-btn" id="heroPrev" aria-label="Previous slide">
            <i class="fa-solid fa-chevron-left"></i>
          </button>
          <div class="hero__dots" id="heroDots">
            <?php foreach ($heroSlides as $index => $slide): ?>
              <button type="button" class="hero__dot <?= $index === 0 ? 'is-active' : '' ?>"
                data-dot-index="<?= $index ?>" aria-label="Go to slide <?= $index + 1 ?>"></button>
            <?php endforeach; ?>
          </div>
          <button type="button" class="hero__control-btn" id="heroNext" aria-label="Next slide">
            <i class="fa-solid fa-chevron-right"></i>
          </button>
        </div>
      </div>
    </div>
  </section>

  <!-- ===================== FILTER BAR ===================== -->
  <div class="filter-bar" role="search" aria-label="Filter vehicles">
    <form id="filterForm" method="get" class="filter-bar__inner">
      <div class="filter-bar__field filter-bar__search">
        <label class="filter-bar__label" for="search">Search</label>
        <div class="filter-bar__input-wrap">
          <i class="fa-solid fa-magnifying-glass"></i>
          <input type="text" id="search" name="search" class="filter-bar__input" placeholder="Brand, model or city…"
            value="<?= htmlspecialchars($searchFilter) ?>" autocomplete="off">
        </div>
      </div>

      <div class="filter-bar__field">
        <label class="filter-bar__label" for="type">Vehicle Type</label>
        <select id="type" name="type" class="filter-bar__select">
          <option value="All" <?= $typeFilter === 'All' ? 'selected' : '' ?>>All Types</option>
          <option value="Car" <?= $typeFilter === 'Car' ? 'selected' : '' ?>>🚗 Cars</option>
          <option value="Bike" <?= $typeFilter === 'Bike' ? 'selected' : '' ?>>🏍️ Bikes</option>
          <option value="Truck" <?= $typeFilter === 'Truck' ? 'selected' : '' ?>>🚚 Trucks</option>
          <option value="Bus" <?= $typeFilter === 'Bus' ? 'selected' : '' ?>>🚌 Buses</option>
        </select>
      </div>

      <div class="filter-bar__field">
        <label class="filter-bar__label" for="tier">Collection</label>
        <select id="tier" name="tier" class="filter-bar__select">
          <option value="All" <?= $tierFilter === 'All' ? 'selected' : '' ?>>All Tiers</option>
          <option value="Silver" <?= $tierFilter === 'Silver' ? 'selected' : '' ?>>🥈 Silver</option>
          <option value="Gold" <?= $tierFilter === 'Gold' ? 'selected' : '' ?>>🥇 Gold</option>
          <option value="Premium" <?= $tierFilter === 'Premium' ? 'selected' : '' ?>>👑 Premium</option>
        </select>
      </div>

      <button type="submit" class="filter-bar__btn" id="filterBtn">
        <i class="fa-solid fa-sliders"></i> Filter
      </button>
    </form>
  </div>

  <!-- ===================== FLEET GRID ===================== -->
  <main class="section section--fleet" id="fleet">
    <div class="section__header">
      <h2 class="section__title">Our <span>Fleet</span></h2>
      <span class="section__count" id="vehicleCount"><?= $totalVehicles ?> vehicle<?= $totalVehicles === 1 ? '' : 's' ?> found</span>
    </div>

    <?php if (empty($vehicles)): ?>
      <div class="empty-state">
        <i class="fa-solid fa-car-burst"></i>
        <h3>No vehicles found</h3>
        <p>Try adjusting the filters or clearing the search.</p>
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
            <!-- Image -->
            <div class="vcard__image-wrap">
              <?php if ($image && file_exists(__DIR__ . '/' . $image)): ?>
                <img src="<?= htmlspecialchars($image) ?>"
                  alt="<?= htmlspecialchars($v->getBrand() . ' ' . $v->getModel()) ?>" loading="lazy">
              <?php else: ?>
                <div class="vcard__image-placeholder">
                  <?= $typeEmojis[$v->getType()] ?? '🚗' ?>
                </div>
              <?php endif; ?>
              <span class="vcard__badge vcard__badge--<?= strtolower($tier) ?>">
                <?php
                $tierIcon = ['Silver' => 'fa-shield-halved', 'Gold' => 'fa-star', 'Premium' => 'fa-crown'];
                ?>
                <i class="fa-solid <?= $tierIcon[$tier] ?>"></i> <?= $tier ?>
              </span>
              <span class="vcard__avail-dot <?= $avail ? '' : 'vcard__avail-dot--no' ?>"
                title="<?= $avail ? 'Available' : 'Unavailable' ?>"></span>
              <button type="button" class="btn-wishlist" data-vehicle-id="<?= $v->getId() ?>"
                title="<?= in_array($v->getId(), $wishlistedIds, true) ? 'Remove from wishlist' : 'Add to wishlist' ?>"
                style="position:absolute;top:34px;right:10px;width:34px;height:34px;border-radius:50%;background:rgba(255,255,255,0.92);border:none;display:flex;align-items:center;justify-content:center;cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,0.15);z-index:2;">
                <i class="fa-<?= in_array($v->getId(), $wishlistedIds, true) ? 'solid' : 'regular' ?> fa-heart"
                  style="color:<?= in_array($v->getId(), $wishlistedIds, true) ? '#ef4444' : '#94a3b8' ?>;font-size:15px;"></i>
              </button>
            </div>

            <!-- Body -->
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
              <div class="vcard__location">
                <i class="fa-solid fa-location-dot"></i>
                <?= htmlspecialchars($v->getLocation()) ?>
              </div>
              <?php if ($v->getDescription()): ?>
                <p class="vcard__desc"><?= htmlspecialchars($v->getDescription()) ?></p>
              <?php endif; ?>

              <div class="vcard__footer">
                <div class="vcard__price">
                  ₹<?= number_format($v->rentPerDay(), 0) ?>
                  <span>/ day</span>
                </div>
                <?php if ($avail): ?>
                  <button type="button" class="vcard__btn btn-book" data-id="<?= $v->getId() ?>"
                    data-name="<?= htmlspecialchars($v->getBrand() . ' ' . $v->getModel()) ?>"
                    data-type="<?= $v->getType() ?>" data-tier="<?= $tier ?>" data-rate="<?= $v->rentPerDay() ?>"
                    data-location="<?= htmlspecialchars($v->getLocation()) ?>"
                    data-image="<?= htmlspecialchars($image ?: '') ?>"
                    data-gallery="<?= htmlspecialchars(json_encode($galleryByVehicle[$v->getId()] ?? [])) ?>"
                    data-description="<?= htmlspecialchars($v->getDescription() ?: '') ?>"
                    aria-label="Book <?= htmlspecialchars($v->getBrand() . ' ' . $v->getModel()) ?>">
                    Book <i class="fa-solid fa-arrow-right"></i>
                  </button>
                <?php else: ?>
                  <button class="vcard__btn vcard__btn--disabled" disabled><?= $isCurrentlyRented ? 'Currently Rented' : 'Unavailable' ?></button>
                <?php endif; ?>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>

      <?php if ($totalPages > 1): ?>
      <div class="pagination" style="display:flex;justify-content:center;align-items:center;gap:8px;margin-top:32px;flex-wrap:wrap;">
        <?php
          $qs = $_GET;
          $pageUrl = function (int $p) use ($qs): string {
              $qs['page'] = $p;
              return '?' . http_build_query($qs);
          };
        ?>
        <?php if ($page > 1): ?>
          <a href="<?= htmlspecialchars($pageUrl($page - 1)) ?>" style="padding:8px 14px;border-radius:8px;border:1.5px solid var(--slate-200,#e2e8f0);color:#111827;text-decoration:none;font-weight:600;font-size:14px;">
            <i class="fa-solid fa-chevron-left"></i> Prev
          </a>
        <?php endif; ?>

        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
          <?php if ($p === $page): ?>
            <span style="padding:8px 14px;border-radius:8px;background:#111827;color:#fff;font-weight:700;font-size:14px;"><?= $p ?></span>
          <?php elseif ($p === 1 || $p === $totalPages || abs($p - $page) <= 1): ?>
            <a href="<?= htmlspecialchars($pageUrl($p)) ?>" style="padding:8px 14px;border-radius:8px;border:1.5px solid var(--slate-200,#e2e8f0);color:#111827;text-decoration:none;font-weight:600;font-size:14px;"><?= $p ?></a>
          <?php elseif (abs($p - $page) === 2): ?>
            <span style="color:var(--slate-400,#94a3b8);">…</span>
          <?php endif; ?>
        <?php endfor; ?>

        <?php if ($page < $totalPages): ?>
          <a href="<?= htmlspecialchars($pageUrl($page + 1)) ?>" style="padding:8px 14px;border-radius:8px;border:1.5px solid var(--slate-200,#e2e8f0);color:#111827;text-decoration:none;font-weight:600;font-size:14px;">
            Next <i class="fa-solid fa-chevron-right"></i>
          </a>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    <?php endif; ?>
  </main>

  <!-- ===================== BOOKING MODAL ===================== -->
  <div class="modal-overlay" id="modalOverlay" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal">
      <div class="modal__header">
        <button class="modal__close" id="modalClose" aria-label="Close booking modal">
          <i class="fa-solid fa-xmark"></i>
        </button>
        <p class="modal__eyebrow" id="modalTier">Gold Collection · Car</p>
        <h2 class="modal__title" id="modalTitle">Vehicle Name</h2>
        <p class="modal__sub" id="modalLocation"><i class="fa-solid fa-location-dot"></i> Location</p>
      </div>

      <div class="modal__body">
        <!-- Login notice (shown when not logged in) -->
        <?php if (!$isLoggedIn): ?>
          <div class="login-notice" id="loginNotice">
            <i class="fa-solid fa-lock"></i>
            <p>Please log in to book a vehicle and save your rental history.</p>
            <a href="login.php" class="auth-btn"
              style="display:inline-flex;width:auto;padding:10px 24px;margin:0 auto;font-size:14px;">
              <i class="fa-solid fa-right-to-bracket"></i> Login to Continue
            </a>
          </div>
        <?php endif; ?>

        <div id="bookingForm" <?= !$isLoggedIn ? 'style="display:none"' : '' ?>>
          <div class="modal__grid">
            <section class="modal__panel modal__panel--details">
              <div class="modal__visual">
                <img id="modalVehicleImage" alt="Vehicle preview" loading="lazy">
                <div class="modal__visual-placeholder" id="modalVehiclePlaceholder">
                  <i class="fa-solid fa-car-side"></i>
                  <span>Vehicle preview</span>
                </div>
              </div>
              <div id="modalGalleryStrip" style="display:none;gap:6px;margin-top:8px;overflow-x:auto;padding-bottom:4px;"></div>
              <div class="modal__details">
                <div class="modal__meta-chip" id="modalRegNumber">Registration pending</div>
                <p class="modal__details-text" id="modalDescription">Select a pickup time to see booking details.</p>
                <div class="modal__details-grid">
                  <div>
                    <span>Collection</span>
                    <strong id="modalTierLabel">—</strong>
                  </div>
                  <div>
                    <span>Location</span>
                    <strong id="modalLocationLabel">—</strong>
                  </div>
                </div>
              </div>
            </section>

            <section class="modal__panel modal__panel--controls">
              <label class="pickup-field">
                <span>Pickup date & time</span>
                <input type="datetime-local" id="pickupDateTime" required>
              </label>

              <div class="duration-picker">
                <div class="duration-stepper">
                  <span>Days</span>
                  <div class="stepper-controls">
                    <button type="button" class="stepper-btn" id="dayMinus" aria-label="Decrease days">−</button>
                    <span id="dayCount">0</span>
                    <button type="button" class="stepper-btn" id="dayPlus" aria-label="Increase days">+</button>
                  </div>
                </div>
                <div class="duration-stepper">
                  <span>Hours</span>
                  <div class="stepper-controls">
                    <button type="button" class="stepper-btn" id="hourMinus" aria-label="Decrease hours">−</button>
                    <span id="hourCount">0</span>
                    <button type="button" class="stepper-btn" id="hourPlus" aria-label="Increase hours">+</button>
                  </div>
                </div>
                <div class="duration-stepper">
                  <span>Minutes</span>
                  <div class="stepper-controls">
                    <button type="button" class="stepper-btn" id="minuteMinus" aria-label="Decrease minutes">−</button>
                    <span id="minuteCount">0</span>
                    <button type="button" class="stepper-btn" id="minutePlus" aria-label="Increase minutes">+</button>
                  </div>
                </div>
              </div>

              <!-- Coupon code -->
              <div class="coupon-box" style="margin:14px 0;">
                <label style="display:block;font-weight:700;font-size:13px;margin-bottom:6px;">Have a coupon code?</label>
                <div style="display:flex;gap:8px;">
                  <input type="text" id="couponInput" class="form-control" placeholder="Enter coupon code" autocomplete="off" style="flex:1;min-width:0;padding-left:14px;text-transform:uppercase;">
                  <button type="button" class="btn-secondary" id="btnApplyCoupon" style="width:auto;flex-shrink:0;white-space:nowrap;padding:0 18px;">Apply</button>
                </div>
                <div id="couponMessage" style="font-size:12.5px;margin-top:6px;display:none;"></div>
              </div>

              <div class="receipt" id="receipt">
                <div class="receipt__row">
                  <span>Pickup</span>
                  <strong id="rPickup">Select time</strong>
                </div>
                <div class="receipt__row">
                  <span>Return</span>
                  <strong id="rReturn">Select time</strong>
                </div>
                <div class="receipt__row">
                  <span>Rent per day</span>
                  <strong id="rRentPerDay">₹0</strong>
                </div>
                <div class="receipt__row">
                  <span id="rDaysLabel">Total for 1 day</span>
                  <strong id="rTotal">₹0</strong>
                </div>
                <div class="receipt__row receipt__row--discount" id="rDiscountRow" style="display:none;">
                  <span id="rDiscountLabel">Discount</span>
                  <strong id="rDiscountPct">0% Off</strong>
                </div>
                <div class="receipt__row receipt__row--final">
                  <span>Final Payable</span>
                  <strong id="rFinal">₹0</strong>
                </div>
                <div class="receipt__gps" id="rGps">
                  <i class="fa-solid fa-location-dot"></i>
                  <span id="rGpsText">Loading…</span>
                </div>
              </div>

              <!-- Payment method -->
              <div class="payment-method" id="paymentMethodBlock" style="margin:16px 0;">
                <label style="display:block;font-weight:700;font-size:13px;margin-bottom:8px;">Payment Method</label>
                <div style="display:flex;gap:10px;">
                  <label style="flex:1;display:flex;align-items:center;gap:8px;border:1.5px solid var(--slate-200,#e2e8f0);border-radius:10px;padding:10px 12px;cursor:pointer;">
                    <input type="radio" name="paymentMethod" id="payCOD" value="COD" checked>
                    <span><i class="fa-solid fa-money-bill-wave"></i> Cash on Delivery</span>
                  </label>
                  <label style="flex:1;display:flex;align-items:center;gap:8px;border:1.5px solid var(--slate-200,#e2e8f0);border-radius:10px;padding:10px 12px;cursor:pointer;">
                    <input type="radio" name="paymentMethod" id="payUPI" value="UPI">
                    <span><i class="fa-solid fa-mobile-screen-button"></i> UPI</span>
                  </label>
                </div>

                <div id="upiPayBox" style="display:none;margin-top:12px;padding:12px;background:var(--slate-50,#f8fafc);border-radius:10px;">
                  <p style="margin:0 0 8px;font-size:13px;">
                    Pay the <strong>Final Payable</strong> amount to this UPI ID using any UPI app (GPay / PhonePe / Paytm), then enter the transaction ID below. Our team will verify it shortly.
                  </p>
                  <div style="display:flex;align-items:center;gap:8px;background:#fff;border:1px dashed var(--slate-300,#cbd5e1);border-radius:8px;padding:8px 10px;margin-bottom:10px;">
                    <i class="fa-solid fa-qrcode"></i>
                    <code id="adminUpiIdText" style="font-weight:700;"><?= htmlspecialchars($adminUpiId) ?></code>
                    <span style="color:var(--slate-400,#94a3b8);font-size:12px;">(<?= htmlspecialchars($adminUpiName) ?>)</span>
                  </div>
                  <label for="upiTransactionId" style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">UPI Transaction / Reference ID</label>
                  <input type="text" id="upiTransactionId" class="form-control" placeholder="e.g. 987654321012" autocomplete="off">
                  <div id="upiTxnError" style="color:var(--a-danger,#dc2626);font-size:12px;margin-top:6px;display:none;"></div>
                </div>
              </div>

              <button class="btn-primary" id="btnConfirm">
                <i class="fa-solid fa-check"></i> Confirm Booking
              </button>
            </section>
          </div>
        </div>

        <!-- Success state -->
        <div class="modal__success" id="modalSuccess">
          <div class="modal__success-icon">
            <i class="fa-solid fa-check"></i>
          </div>
          <h3>Booking Confirmed! 🎉</h3>
          <p>Your rental has been saved. Check your profile for details.</p>
          <br>
          <button class="btn-primary" id="btnDone">
            <i class="fa-solid fa-arrow-right"></i> Done
          </button>
        </div>
      </div>
    </div>
  </div>

  <?php require_once __DIR__ . '/includes/footer.php'; ?>

  <!-- TOAST -->
  <div class="toast" id="toast" role="alert" aria-live="polite"></div>

  <script src="assets/js/app.js?v=2"></script>
</body>

</html>