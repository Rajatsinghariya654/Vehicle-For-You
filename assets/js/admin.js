// ================================================================
// Vehicle For You — Admin JS
// Shared utilities for all admin pages
// ================================================================
(function () {
  'use strict';

  // ---- Sidebar mobile toggle ----
  const sidebarToggle = document.getElementById('sidebarToggle');
  const adminSidebar  = document.getElementById('adminSidebar');

  sidebarToggle?.addEventListener('click', () => {
    adminSidebar?.classList.toggle('is-open');
  });

  // Close sidebar when clicking outside on mobile
  document.addEventListener('click', (e) => {
    if (adminSidebar && adminSidebar.classList.contains('is-open')) {
      if (!adminSidebar.contains(e.target) && e.target !== sidebarToggle) {
        adminSidebar.classList.remove('is-open');
      }
    }
  });

  // ---- Login page: password show/hide toggle ----
  const togglePwd = document.getElementById('togglePwd');
  const pwdInput  = document.getElementById('password');
  const eyeIcon   = document.getElementById('eyeIcon');

  togglePwd?.addEventListener('click', () => {
    const isText = pwdInput.type === 'text';
    pwdInput.type = isText ? 'password' : 'text';
    eyeIcon.className = isText ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash';
  });

})();