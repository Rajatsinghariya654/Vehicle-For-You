<?php
if (session_status() === PHP_SESSION_NONE) session_start();
// Already logged in? go home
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
<title>Login — Vehicle For You</title>
<link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
<meta name="description" content="Login to your Vehicle For You account to book vehicles and view rental history.">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<div class="auth-page">

  <!-- Left visual panel -->
  <div class="auth-visual" style="background-image:url('assets/images/LoginImages/haidong-liang-1keMi3aD1gg-unsplash.jpg')">
    <a href="index.php" class="auth-visual__logo">
      <div class="auth-logo__icon"><img src="assets/images/logo.png" alt="Vehicle For You" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;"></div>
      <div class="auth-logo__text">Vehicle <span>For You</span></div>
    </a>

    <div class="auth-visual__content">
      <h2>Manage your fleet, from booking to breakdown.</h2>
      <p>One dashboard for customers and vehicle admins to track bookings, service status, and availability in real time.</p>
      <div class="auth-visual__quote">
        <p>"Cut our fleet turnaround time by 40% in the first month."</p>
        <span>Amara Singh - Ops Lead, Continental Cabs</span>
      </div>
    </div>
  </div>

  <!-- Right form panel -->
  <div class="auth-panel">
  <div class="auth-panel__inner">

    <h1 class="auth-title">Welcome back</h1>
    <p class="auth-sub">Enter your details to continue</p>

    <!-- Error Message -->
    <div class="auth-error" id="authError" role="alert"></div>

    <!-- Login Form -->
    <form id="loginForm" novalidate>
      <div class="form-group">
        <label for="email">Email Address</label>
        <div class="input-wrap">
          <i class="fa-solid fa-envelope"></i>
          <input
            type="email"
            id="email"
            name="email"
            class="form-control"
            placeholder="you@example.com"
            required
            autocomplete="email"
          >
        </div>
      </div>

      <div class="form-group">
        <label for="password">Password</label>
        <div class="input-wrap" style="position:relative">
          <i class="fa-solid fa-lock"></i>
          <input
            type="password"
            id="password"
            name="password"
            class="form-control"
            placeholder="Your password"
            required
            autocomplete="current-password"
          >
          <button type="button" id="togglePwd" style="position:absolute;right:14px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--slate-400);cursor:pointer;padding:0;">
            <i class="fa-solid fa-eye" id="eyeIcon"></i>
          </button>
        </div>
        <div style="text-align:right;margin-top:6px;">
          <a href="forgot_password.php" style="font-size:13px;color:var(--amber-dark,#f59e0b);font-weight:600;">Forgot password?</a>
        </div>
      </div>

      <button type="submit" class="auth-btn" id="loginBtn">
        <i class="fa-solid fa-right-to-bracket"></i> Login
      </button>
    </form>

    <p class="auth-switch">Don't have an account? <a href="register.php">Register</a></p>
    <p class="auth-switch"><a href="index.php">← Browse without account</a></p>

  </div>
  </div>
</div>

<script>
(function () {
  // Password toggle
  const togglePwd = document.getElementById('togglePwd');
  const pwdInput  = document.getElementById('password');
  const eyeIcon   = document.getElementById('eyeIcon');
  togglePwd?.addEventListener('click', () => {
    const isText = pwdInput.type === 'text';
    pwdInput.type = isText ? 'password' : 'text';
    eyeIcon.className = isText ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash';
  });

  // Form submit
  const form      = document.getElementById('loginForm');
  const loginBtn  = document.getElementById('loginBtn');
  const errorDiv  = document.getElementById('authError');

  function showError(msg) {
    errorDiv.textContent = msg;
    errorDiv.classList.add('is-visible');
  }
  function hideError() { errorDiv.classList.remove('is-visible'); }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    hideError();
    loginBtn.disabled = true;
    loginBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Logging in…';

    const fd = new FormData();
    fd.append('action',   'login');
    fd.append('email',    document.getElementById('email').value.trim());
    fd.append('password', document.getElementById('password').value);

    try {
      const res  = await fetch('ajax/auth.php', { method: 'POST', body: fd });
      const data = await res.json();
      if (data.error) {
        showError(data.error);
        loginBtn.disabled = false;
        loginBtn.innerHTML = '<i class="fa-solid fa-right-to-bracket"></i> Login';
      } else {
        loginBtn.innerHTML = '<i class="fa-solid fa-check"></i> Success!';
        window.location.href = data.redirect || 'index.php';
      }
    } catch {
      showError('Network error. Please try again.');
      loginBtn.disabled = false;
      loginBtn.innerHTML = '<i class="fa-solid fa-right-to-bracket"></i> Login';
    }
  });
})();
</script>
</body>
</html>