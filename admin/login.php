<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!empty($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../config/database.php';

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username && $password) {
        $pdo  = getDbConnection();

        require_once __DIR__ . '/../includes/RateLimiter.php';
        $blockedMessage = RateLimiter::check($pdo, 'admin');

        if ($blockedMessage) {
            $error = $blockedMessage;
        } else {
            $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = :u LIMIT 1");
            $stmt->execute(['u' => $username]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, $admin['password_hash'])) {
                RateLimiter::clear($pdo, 'admin');
                $_SESSION['admin_id']   = $admin['id'];
                $_SESSION['admin_user'] = $admin['username'];
                header('Location: index.php');
                exit;
            } else {
                RateLimiter::recordFailure($pdo, 'admin');
                $error = 'Invalid username or password.';
            }
        }
    } else {
        $error = 'Both fields are required.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login — Vehicle For You</title>
<link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="../assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="../assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="../assets/images/apple-touch-icon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<div class="admin-auth-page">

  <!-- Left visual panel -->
 <div class="admin-auth-visual" style="background-image:url('../assets/images/LoginImages/adrien-vajas-Apa13LFPClU-unsplash.jpg')">
    <div class="admin-auth-visual__logo">
      <div class="icon"><img src="../assets/images/logo.png" alt="Vehicle For You" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;"></div>
      <div class="admin-auth-visual__logo-text">Vehicle <span>For You</span></div>
    </div>

    <div class="admin-auth-visual__content">
      <h2>Manage your fleet, from booking to breakdown.</h2>
      <p>One dashboard for customers and vehicle admins to track bookings, service status, and availability in real time.</p>
      <div class="admin-auth-visual__quote">
        <p>"Cut our fleet turnaround time by 40% in the first month."</p>
        <span>Krrishvardhan - Ops Lead, Continental Cabs</span>
      </div>
    </div>
  </div>

  <!-- Right form panel -->
  <div class="admin-auth-panel">
  <div class="admin-auth-panel__inner">

    <h1 class="admin-auth-title">Admin Login</h1>
    <p class="admin-auth-sub">Enter your details to access the dashboard</p>

    <?php if ($error): ?>
    <div class="admin-auth-error is-visible"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" novalidate>
      <div class="admin-auth-group">
        <label for="username">Username</label>
        <div class="admin-auth-input-wrap">
          <i class="fa-solid fa-user"></i>
          <input
            type="text" id="username" name="username"
            class="admin-auth-control"
            placeholder="admin" required autocomplete="username"
            value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
          >
        </div>
      </div>

      <div class="admin-auth-group">
        <label for="password">Password</label>
        <div class="admin-auth-input-wrap">
          <i class="fa-solid fa-lock"></i>
          <input
            type="password" id="password" name="password"
            class="admin-auth-control"
            placeholder="********" required autocomplete="current-password"
          >
          <button type="button" id="togglePwd" class="admin-auth-toggle-pwd">
            <i class="fa-solid fa-eye" id="eyeIcon"></i>
          </button>
        </div>
      </div>

      <button type="submit" class="admin-auth-btn">
        <i class="fa-solid fa-right-to-bracket"></i> Login to Admin
      </button>
    </form>

    <p class="admin-auth-switch"><a href="../index.php">← Back to main site</a></p>

  </div>
  </div>
</div>

<script src="../assets/js/admin.js"></script>

</body>
</html>