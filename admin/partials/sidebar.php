<?php
// Shared admin sidebar partial
$currentPage = basename($_SERVER['PHP_SELF']);
$adminName   = $_SESSION['admin_user'] ?? 'Admin';
?>
<aside class="sidebar" id="adminSidebar">
  <!-- Logo -->
  <div class="sidebar__logo">
    <div class="sidebar__logo-icon"><img src="../assets/images/logo.png" alt="Vehicle For You" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;"></div>
    <div class="sidebar__logo-text">Vehicle <span>For You</span></div>
    <span class="sidebar__badge">Admin</span>
  </div>

  <!-- Nav -->
  <nav class="sidebar__nav" aria-label="Admin navigation">
    <div class="sidebar__section">Main</div>
    <a href="index.php"    class="sidebar__link <?= $currentPage==='index.php'    ?'active':'' ?>">
      <i class="fa-solid fa-chart-line"></i> Dashboard
    </a>
    <a href="analytics.php" class="sidebar__link <?= $currentPage==='analytics.php' ?'active':'' ?>">
      <i class="fa-solid fa-chart-pie"></i> Analytics
    </a>
    <a href="vehicles.php" class="sidebar__link <?= $currentPage==='vehicles.php' ?'active':'' ?>">
      <i class="fa-solid fa-car-side"></i> Vehicles
    </a>

    <div class="sidebar__section">Reports</div>
    <a href="rentals.php"  class="sidebar__link <?= $currentPage==='rentals.php'  ?'active':'' ?>">
      <i class="fa-solid fa-calendar-check"></i> Rentals
    </a>
    <a href="users.php"    class="sidebar__link <?= $currentPage==='users.php'    ?'active':'' ?>">
      <i class="fa-solid fa-users"></i> Users
    </a>
    <a href="membership.php" class="sidebar__link <?= $currentPage==='membership.php' ?'active':'' ?>">
      <i class="fa-solid fa-crown"></i> Membership
    </a>

    <div class="sidebar__section">Site</div>
    <a href="../index.php" class="sidebar__link" target="_blank">
      <i class="fa-solid fa-globe"></i> View Website <i class="fa-solid fa-arrow-up-right-from-square" style="font-size:11px;margin-left:auto;opacity:.5;"></i>
    </a>
    <a href="logout.php" class="sidebar__link" style="color:var(--a-danger);">
      <i class="fa-solid fa-right-from-bracket"></i> Logout
    </a>
  </nav>

  <!-- Admin info -->
  <div class="sidebar__footer">
    <div class="sidebar__admin">
      <div class="sidebar__avatar"><?= strtoupper(substr($adminName,0,1)) ?></div>
      <div class="sidebar__admin-info">
        <div class="sidebar__admin-name"><?= htmlspecialchars($adminName) ?></div>
        <small>Super Admin</small>
      </div>
    </div>
  </div>
</aside>
