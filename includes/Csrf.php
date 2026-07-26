<?php
/**
 * includes/Csrf.php
 * Minimal CSRF protection: one token per session, checked on every
 * state-changing POST request.
 */

class Csrf
{
    public static function token(): string
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /** Outputs a ready-to-use hidden <input> field. */
    public static function field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(self::token()) . '">';
    }

    /**
     * Verifies the token from $_POST['csrf_token']. On mismatch, sends a
     * 403 response and stops execution — call this at the top of any
     * script that handles a POST request.
     */
    public static function verify(): void
    {
        if (session_status() === PHP_SESSION_NONE) session_start();

        $submitted = $_POST['csrf_token'] ?? '';
        $expected  = $_SESSION['csrf_token'] ?? '';

        if (!$expected || !$submitted || !hash_equals($expected, $submitted)) {
            http_response_code(403);
            if (self::wantsJson()) {
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Your session has expired. Please refresh the page and try again.']);
            } else {
                echo 'Security check failed (invalid or expired form token). Please go back, refresh the page, and try again.';
            }
            exit;
        }
    }

    private static function wantsJson(): bool
    {
        return isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
            || str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/ajax/')
            || str_contains($_SERVER['REQUEST_URI'] ?? '', '/ajax/');
    }
}
