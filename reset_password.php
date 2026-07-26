<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$token = trim($_GET['token'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset Password — Vehicle For You</title>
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
    </div>
  </div>

  <div class="auth-panel">
  <div class="auth-panel__inner">

    <?php if ($token === ''): ?>
      <h1 class="auth-title">Invalid link</h1>
      <p class="auth-sub">This password reset link is missing its token.</p>
      <p class="auth-switch"><a href="forgot_password.php">Request a new reset link</a></p>
    <?php else: ?>
      <h1 class="auth-title">Choose a new password</h1>
      <p class="auth-sub">Enter and confirm your new password below</p>

      <div class="auth-error" id="authError" role="alert"></div>
      <div class="auth-error" id="authSuccess" role="status" style="background:rgba(34,197,94,0.1);color:#16a34a;border-color:rgba(34,197,94,0.3);"></div>

      <form id="resetForm" novalidate>
        <input type="hidden" id="token" value="<?= htmlspecialchars($token) ?>">
        <div class="form-group">
          <label for="password">New Password</label>
          <div class="input-wrap">
            <i class="fa-solid fa-lock"></i>
            <input type="password" id="password" class="form-control" placeholder="At least 6 characters" required autocomplete="new-password" minlength="6">
          </div>
        </div>
        <div class="form-group">
          <label for="confirm">Confirm New Password</label>
          <div class="input-wrap">
            <i class="fa-solid fa-lock"></i>
            <input type="password" id="confirm" class="form-control" placeholder="Re-enter password" required autocomplete="new-password" minlength="6">
          </div>
        </div>

        <button type="submit" class="auth-btn" id="submitBtn">
          <i class="fa-solid fa-check"></i> Reset Password
        </button>
      </form>
      <p class="auth-switch"><a href="login.php">← Back to login</a></p>
    <?php endif; ?>

  </div>
  </div>
</div>

<script>
(function () {
  const form = document.getElementById('resetForm');
  if (!form) return;
  const btn = document.getElementById('submitBtn');
  const errorDiv = document.getElementById('authError');
  const successDiv = document.getElementById('authSuccess');

  function showError(msg) { errorDiv.textContent = msg; errorDiv.classList.add('is-visible'); successDiv.classList.remove('is-visible'); }
  function showSuccess(msg) { successDiv.textContent = msg; successDiv.classList.add('is-visible'); errorDiv.classList.remove('is-visible'); }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    errorDiv.classList.remove('is-visible');
    successDiv.classList.remove('is-visible');

    const password = document.getElementById('password').value;
    const confirm = document.getElementById('confirm').value;
    if (password !== confirm) { showError('Passwords do not match.'); return; }
    if (password.length < 6) { showError('Password must be at least 6 characters.'); return; }

    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Resetting…';

    const fd = new FormData();
    fd.append('action', 'reset');
    fd.append('token', document.getElementById('token').value);
    fd.append('password', password);
    fd.append('confirm', confirm);

    try {
      const res = await fetch('ajax/password_reset.php', { method: 'POST', body: fd });
      const data = await res.json();
      if (data.error) {
        showError(data.error);
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-check"></i> Reset Password';
      } else {
        showSuccess(data.message + ' Redirecting to login…');
        setTimeout(() => window.location.href = 'login.php', 1800);
      }
    } catch {
      showError('Network error. Please try again.');
      btn.disabled = false;
      btn.innerHTML = '<i class="fa-solid fa-check"></i> Reset Password';
    }
  });
})();
</script>
</body>
</html>
