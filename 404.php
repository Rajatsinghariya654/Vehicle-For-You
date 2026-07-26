<?php
if (session_status() === PHP_SESSION_NONE) session_start();
http_response_code(404);
$isLoggedIn = !empty($_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Page Not Found — Vehicle For You</title>
<meta name="robots" content="noindex">
<link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
<style>
.error-page {
  min-height: 70vh; display: flex; flex-direction: column; align-items: center; justify-content: center;
  text-align: center; padding: 40px 20px;
}
.error-page__code { font-size: 96px; font-weight: 800; color: #111827; line-height: 1; margin-bottom: 8px; }
.error-page__code span { color: var(--amber-dark, #f59e0b); }
.error-page__title { font-size: 22px; font-weight: 700; margin-bottom: 10px; }
.error-page__text { color: #64748b; max-width: 420px; margin-bottom: 28px; }
.error-page__icon { font-size: 48px; color: var(--amber-dark, #f59e0b); margin-bottom: 20px; }
</style>
</head>
<body>

<nav class="navbar">
  <div class="navbar__inner">
    <a href="index.php" class="navbar__logo">
      <div class="navbar__logo-icon"><img src="assets/images/logo.png" alt="Vehicle For You" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;"></div>
      <div class="navbar__logo-text">Vehicle <span>For You</span></div>
    </a>
    <div class="navbar__links">
      <a href="index.php" class="navbar__link">Fleet</a>
      <?php if ($isLoggedIn): ?><a href="profile.php" class="navbar__link">My Bookings</a><?php endif; ?>
    </div>
  </div>
</nav>

<div class="error-page">
  <div class="error-page__icon"><i class="fa-solid fa-car-burst"></i></div>
  <div class="error-page__code">4<span>0</span>4</div>
  <div class="error-page__title">Looks like this road doesn't exist</div>
  <p class="error-page__text">The page you're looking for may have been moved, renamed, or never existed. Let's get you back on track.</p>
  <a href="index.php" class="btn-primary" style="text-decoration:none;display:inline-flex;align-items:center;gap:8px;">
    <i class="fa-solid fa-house"></i> Back to Fleet
  </a>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
