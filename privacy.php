<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$isLoggedIn = !empty($_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Privacy Policy — Vehicle For You</title>
<meta name="description" content="How Vehicle For You collects, uses, and protects your personal information.">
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
  <h1>Privacy Policy</h1>
  <p class="updated">Last updated: July 2026</p>

  <p>This policy explains what information Vehicle For You collects, how we use it, and the choices you have.</p>

  <h2>1. Information We Collect</h2>
  <ul>
    <li>Account details: name, email, phone number, city, and password (stored securely hashed, never in plain text).</li>
    <li>Booking information: pickup/return dates, vehicle selected, and payment method chosen.</li>
    <li>Payment references: for UPI payments, the transaction ID you submit for verification (we do not store your UPI PIN or banking credentials — payments are made directly between you and us via your UPI app).</li>
  </ul>

  <h2>2. How We Use Your Information</h2>
  <ul>
    <li>To process bookings, memberships, and payment confirmations.</li>
    <li>To send booking confirmations, payment/fine verification updates, and return reminders via email.</li>
    <li>To improve our fleet, pricing, and service based on booking patterns.</li>
  </ul>

  <h2>3. Data Sharing</h2>
  <p>We do not sell your personal information. Your data is only accessible to authorized Vehicle For You staff for the purpose of managing your bookings.</p>

  <h2>4. Data Security</h2>
  <p>Passwords are stored using industry-standard hashing (bcrypt). We take reasonable technical measures to protect your data, including restricting uploaded file execution and validating all inputs against common web vulnerabilities.</p>

  <h2>5. Your Rights</h2>
  <p>You may update your profile information at any time from "My Profile", or request account deletion by contacting us via the <a href="contact.php" style="color:var(--amber-dark,#f59e0b);font-weight:600;">Contact page</a>.</p>

  <h2>6. Cookies</h2>
  <p>We use session cookies solely to keep you logged in. We do not use third-party tracking or advertising cookies.</p>

  <h2>7. Changes to This Policy</h2>
  <p>We may update this policy periodically. Significant changes will be communicated via email where applicable.</p>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
