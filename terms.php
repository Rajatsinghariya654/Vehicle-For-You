<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$isLoggedIn = !empty($_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Terms of Service — Vehicle For You</title>
<meta name="description" content="Terms of Service for renting vehicles with Vehicle For You.">
<link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
<style>
.legal-page { max-width: 800px; margin: 0 auto; padding: 48px 20px 60px; }
.legal-page h1 { font-size: 32px; font-weight: 800; margin-bottom: 6px; }
.legal-page .updated { color: #64748b; font-size: 13px; margin-bottom: 32px; }
.legal-page h2 { font-size: 19px; font-weight: 700; margin: 32px 0 10px; }
.legal-page p, .legal-page li { color: #475569; line-height: 1.7; font-size: 15px; }
.legal-page ul { padding-left: 20px; margin: 8px 0; }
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
      <?php if ($isLoggedIn): ?>
        <a href="profile.php" class="navbar__link">My Bookings</a>
        <a href="membership.php" class="navbar__link">My Membership</a>
      <?php else: ?>
        <a href="login.php" class="navbar__link">Login</a>
      <?php endif; ?>
    </div>
  </div>
</nav>

<div class="legal-page">
  <h1>Terms of Service</h1>
  <p class="updated">Last updated: July 2026</p>

  <p>Welcome to Vehicle For You. By creating an account or booking a vehicle through our platform, you agree to the following terms.</p>

  <h2>1. Eligibility</h2>
  <p>You must be at least 18 years old and hold a valid driving license appropriate for the vehicle category you are renting.</p>

  <h2>2. Bookings & Payments</h2>
  <ul>
    <li>Bookings are confirmed once payment method is selected (Cash on Delivery or UPI) and, where required, verified by our team.</li>
    <li>Cash on Delivery payments are collected at the time of vehicle pickup.</li>
    <li>UPI payments must be made to the UPI ID shown at checkout, with the transaction ID submitted for verification.</li>
    <li>Bookings may be cancelled free of charge before the scheduled pickup time via "My Bookings".</li>
  </ul>

  <h2>3. Late Returns & Fines</h2>
  <p>Vehicles must be returned by the agreed return time. Late returns incur a fine calculated per hour of delay, payable via UPI. Continued non-return may result in additional charges or legal action.</p>

  <h2>4. Membership</h2>
  <p>Membership plans provide a discount on rental bookings and access to member-exclusive vouchers and fleet updates for the duration of the active plan. Memberships are non-transferable and non-refundable once activated.</p>

  <h2>5. Vehicle Condition & Use</h2>
  <p>Renters are responsible for operating vehicles safely and lawfully, and for any damage caused during the rental period beyond normal wear and tear.</p>

  <h2>6. Liability</h2>
  <p>Vehicle For You is not liable for indirect losses arising from vehicle breakdowns, delays, or third-party actions, except where required by law.</p>

  <h2>7. Changes to These Terms</h2>
  <p>We may update these terms from time to time. Continued use of the platform after changes constitutes acceptance of the revised terms.</p>

  <h2>8. Contact</h2>
  <p>Questions about these terms? Reach out via our <a href="contact.php" style="color:var(--amber-dark,#f59e0b);font-weight:600;">Contact page</a>.</p>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
