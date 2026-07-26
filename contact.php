<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/Csrf.php';

$isLoggedIn = !empty($_SESSION['user_id']);
$pdo = getDbConnection();
$success = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::verify();

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($name === '' || $email === '' || $subject === '' || $message === '') {
        $error = 'Please fill in all fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO contact_messages (name, email, subject, message) VALUES (:name, :email, :subject, :message)"
        );
        $stmt->execute(['name' => $name, 'email' => $email, 'subject' => $subject, 'message' => $message]);
        $success = true;

        try {
            require_once __DIR__ . '/includes/Mailer.php';
            $cfg = require __DIR__ . '/config/mail.php';
            if (!empty($cfg['from_email']) && $cfg['from_email'] !== 'yourbusiness@gmail.com') {
                $body = sprintf(
                    '<p>New contact form submission:</p><p><strong>From:</strong> %s (%s)<br><strong>Subject:</strong> %s</p><p>%s</p>',
                    htmlspecialchars($name), htmlspecialchars($email), htmlspecialchars($subject), nl2br(htmlspecialchars($message))
                );
                Mailer::send($cfg['from_email'], $cfg['from_name'], 'New Contact Message: ' . $subject, Mailer::wrap('New Contact Message', $body));
            }
        } catch (Throwable $e) {
            // Email is best-effort only.
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Contact Us — Vehicle For You</title>
<meta name="description" content="Get in touch with Vehicle For You for bookings, support, or partnership queries.">
<link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
<style>
.contact-page { max-width: 640px; margin: 0 auto; padding: 48px 20px 60px; }
.contact-page h1 { font-size: 32px; font-weight: 800; margin-bottom: 6px; }
.contact-page .sub { color: #64748b; margin-bottom: 32px; }
.contact-success { background: rgba(34,197,94,0.1); color: #16a34a; border: 1px solid rgba(34,197,94,0.3); border-radius: 10px; padding: 14px 16px; margin-bottom: 20px; font-weight: 600; }
.contact-error { background: rgba(220,38,38,0.08); color: #dc2626; border: 1px solid rgba(220,38,38,0.25); border-radius: 10px; padding: 14px 16px; margin-bottom: 20px; font-weight: 600; }
.contact-info { display: flex; gap: 20px; margin-top: 36px; flex-wrap: wrap; }
.contact-info__item { flex: 1; min-width: 160px; background: #f8fafc; border-radius: 12px; padding: 16px; text-align: center; }
.contact-info__item i { font-size: 20px; color: var(--amber-dark, #f59e0b); margin-bottom: 8px; }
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

<div class="contact-page">
  <h1>Get in Touch</h1>
  <p class="sub">Questions about a booking, membership, or partnership? Send us a message.</p>

  <?php if ($success): ?>
    <div class="contact-success"><i class="fa-solid fa-circle-check"></i> Thanks! Your message has been sent — we'll get back to you soon.</div>
  <?php elseif ($error): ?>
    <div class="contact-error"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="post" novalidate>
    <?= Csrf::field() ?>
    <div class="form-group">
      <label for="name">Your Name</label>
      <div class="input-wrap"><i class="fa-solid fa-user"></i>
        <input type="text" id="name" name="name" class="form-control" required value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
      </div>
    </div>
    <div class="form-group">
      <label for="email">Email Address</label>
      <div class="input-wrap"><i class="fa-solid fa-envelope"></i>
        <input type="email" id="email" name="email" class="form-control" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
      </div>
    </div>
    <div class="form-group">
      <label for="subject">Subject</label>
      <div class="input-wrap"><i class="fa-solid fa-tag"></i>
        <input type="text" id="subject" name="subject" class="form-control" required value="<?= htmlspecialchars($_POST['subject'] ?? '') ?>">
      </div>
    </div>
    <div class="form-group">
      <label for="message">Message</label>
      <textarea id="message" name="message" class="form-control" rows="5" required><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
    </div>
    <button type="submit" class="auth-btn"><i class="fa-solid fa-paper-plane"></i> Send Message</button>
  </form>

  <div class="contact-info">
    <div class="contact-info__item"><i class="fa-solid fa-envelope"></i><div>support@vehicleforyou.example</div></div>
    <div class="contact-info__item"><i class="fa-solid fa-phone"></i><div>+91 90000 00000</div></div>
    <div class="contact-info__item"><i class="fa-solid fa-location-dot"></i><div>Jaipur & Jodhpur, Rajasthan</div></div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
