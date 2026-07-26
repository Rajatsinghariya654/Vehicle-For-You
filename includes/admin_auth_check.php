<?php
// Admin-side session auth guard.
// Include at the top of every admin page.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    require_once __DIR__ . '/path_helper.php';
    header('Location: ' . getWebRoot() . '/admin/login.php');
    exit;
}
