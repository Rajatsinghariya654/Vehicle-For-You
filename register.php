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
<title>Create Account — Vehicle For You</title>
<link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="assets/images/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
<meta name="description" content="Create your free Vehicle For You account and start renting vehicles across Rajasthan.">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<div class="auth-page">

  <!-- Left visual panel -->
  <div class="auth-visual" style="background-image:url('assets/images/LoginImages/william-bout-Vsf30J-DCm8-unsplash.jpg')">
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
  <div class="auth-panel__inner" style="max-width:460px">

    <h1 class="auth-title">Create Account</h1>
    <p class="auth-sub">Enter your details to get started</p>

    <div class="auth-error" id="authError" role="alert"></div>

    <form id="regForm" novalidate>
      <div class="form-group">
        <label for="name">Full Name</label>
        <div class="input-wrap">
          <i class="fa-solid fa-user"></i>
          <input type="text" id="name" name="name" class="form-control" placeholder="Rahul Sharma" required autocomplete="name">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label for="email">Email</label>
          <div class="input-wrap">
            <i class="fa-solid fa-envelope"></i>
            <input type="email" id="email" name="email" class="form-control" placeholder="you@email.com" required autocomplete="email">
          </div>
        </div>
        <div class="form-group">
          <label for="phone">Phone</label>
          <div class="input-wrap">
            <i class="fa-solid fa-phone"></i>
            <input type="tel" id="phone" name="phone" class="form-control" placeholder="+91 9876543210" autocomplete="tel">
          </div>
        </div>
      </div>

      <div class="form-group">
        <label for="city">City</label>
        <div class="input-wrap">
          <i class="fa-solid fa-city"></i>
          <input type="text" id="city" name="city" class="form-control" placeholder="Jaipur" autocomplete="address-level2">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label for="password">Password</label>
          <div class="input-wrap" style="position:relative">
            <i class="fa-solid fa-lock"></i>
            <input type="password" id="password" name="password" class="form-control" placeholder="Min 6 characters" required autocomplete="new-password">
            <button type="button" id="togglePwd" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--slate-400);cursor:pointer;padding:0;">
              <i class="fa-solid fa-eye" id="eyeIcon"></i>
            </button>
          </div>
        </div>
        <div class="form-group">
          <label for="confirm">Confirm</label>
          <div class="input-wrap">
            <i class="fa-solid fa-lock-open"></i>
            <input type="password" id="confirm" name="confirm" class="form-control" placeholder="Repeat password" required autocomplete="new-password">
          </div>
        </div>
      </div>

      <button type="submit" class="auth-btn" id="regBtn">
        <i class="fa-solid fa-user-plus"></i> Create Account
      </button>
    </form>

    <p class="auth-switch">Already have an account? <a href="login.php">Login here</a></p>

  </div>
  </div>
</div>

<script>
(function() {
  document.getElementById('togglePwd')?.addEventListener('click', () => {
    const p = document.getElementById('password');
    const e = document.getElementById('eyeIcon');
    const isText = p.type === 'text';
    p.type = isText ? 'password' : 'text';
    e.className = isText ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash';
  });

  const form     = document.getElementById('regForm');
  const regBtn   = document.getElementById('regBtn');
  const errorDiv = document.getElementById('authError');

  function showError(msg) { errorDiv.textContent = msg; errorDiv.classList.add('is-visible'); }
  function hideError()    { errorDiv.classList.remove('is-visible'); }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    hideError();
    regBtn.disabled = true;
    regBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Creating account…';

    const fd = new FormData(form);
    fd.append('action', 'register');

    try {
      const res  = await fetch('ajax/auth.php', { method: 'POST', body: fd });
      const data = await res.json();
      if (data.error) {
        showError(data.error);
        regBtn.disabled = false;
        regBtn.innerHTML = '<i class="fa-solid fa-user-plus"></i> Create Account';
      } else {
        regBtn.innerHTML = '<i class="fa-solid fa-check"></i> Account created!';
        window.location.href = 'index.php';
      }
    } catch {
      showError('Network error. Please try again.');
      regBtn.disabled = false;
      regBtn.innerHTML = '<i class="fa-solid fa-user-plus"></i> Create Account';
    }
  });
})();
</script>
</body>
</html>