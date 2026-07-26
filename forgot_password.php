<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Forgot Password — Vehicle For You</title>
<link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<div class="auth-page">
  <div class="auth-visual" style="background-image:url('assets/images/LoginImages/haidong-liang-1keMi3aD1gg-unsplash.jpg')">
    <a href="index.php" class="auth-visual__logo">
      <div class="auth-logo__icon"><img src="assets/images/logo.png" alt="Vehicle For You" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;"></div>
      <div class="auth-logo__text">Vehicle <span>For You</span></div>
    </a>
    <div class="auth-visual__content">
      <h2>Manage your fleet, from booking to breakdown.</h2>
      <p>One dashboard for customers and vehicle admins to track bookings, service status, and availability in real time.</p>
    </div>
  </div>

  <div class="auth-panel">
  <div class="auth-panel__inner">
    <h1 class="auth-title">Forgot password?</h1>
    <p class="auth-sub">Enter your email and we'll send you a reset link</p>

    <div class="auth-error" id="authError" role="alert"></div>
    <div class="auth-error" id="authSuccess" role="status" style="background:rgba(34,197,94,0.1);color:#16a34a;border-color:rgba(34,197,94,0.3);"></div>

    <form id="forgotForm" novalidate>
      <div class="form-group">
        <label for="email">Email Address</label>
        <div class="input-wrap">
          <i class="fa-solid fa-envelope"></i>
          <input type="email" id="email" name="email" class="form-control" placeholder="you@example.com" required autocomplete="email">
        </div>
      </div>

      <button type="submit" class="auth-btn" id="submitBtn">
        <i class="fa-solid fa-paper-plane"></i> Send Reset Link
      </button>
    </form>

    <p class="auth-switch"><a href="login.php">← Back to login</a></p>
  </div>
  </div>
</div>

<script>
(function () {
  const form = document.getElementById('forgotForm');
  const btn = document.getElementById('submitBtn');
  const errorDiv = document.getElementById('authError');
  const successDiv = document.getElementById('authSuccess');

  function showError(msg) { errorDiv.textContent = msg; errorDiv.classList.add('is-visible'); successDiv.classList.remove('is-visible'); }
  function showSuccess(msg) { successDiv.textContent = msg; successDiv.classList.add('is-visible'); errorDiv.classList.remove('is-visible'); }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    errorDiv.classList.remove('is-visible');
    successDiv.classList.remove('is-visible');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Sending…';

    const fd = new FormData();
    fd.append('action', 'request');
    fd.append('email', document.getElementById('email').value.trim());

    try {
      const res = await fetch('ajax/password_reset.php', { method: 'POST', body: fd });
      const data = await res.json();
      if (data.error) {
        showError(data.error);
      } else {
        showSuccess(data.message);
        form.reset();
      }
    } catch {
      showError('Network error. Please try again.');
    }
    btn.disabled = false;
    btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Send Reset Link';
  });
})();
</script>
</body>
</html>
