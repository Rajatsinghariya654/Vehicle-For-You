<?php
// User-side session auth guard.
// Include at the top of any page that requires the user to be logged in.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    // Store intended URL so we can redirect back after login
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];

    require_once __DIR__ . '/path_helper.php';
    header('Location: ' . getWebRoot() . '/login.php');
    exit;
}
