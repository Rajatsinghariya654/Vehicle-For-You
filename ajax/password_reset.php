<?php
/**
 * ajax/password_reset.php
 * action=request : user submits their email -> we email them a reset link
 * action=reset    : user submits token + new password -> password updated
 */

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/path_helper.php';

$pdo = getDbConnection();
$action = $_POST['action'] ?? '';

if ($action === 'request') {
    $email = trim($_POST['email'] ?? '');
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['error' => 'Please enter a valid email address.']);
        exit;
    }

    // Basic rate limiting so this can't be used to spam an inbox.
    require_once __DIR__ . '/../includes/RateLimiter.php';
    if (RateLimiter::check($pdo, 'password_reset')) {
        echo json_encode(['error' => 'Too many requests. Please try again later.']);
        exit;
    }
    RateLimiter::recordFailure($pdo, 'password_reset');

    $stmt = $pdo->prepare("SELECT id, name, email FROM users WHERE email = :email LIMIT 1");
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch();

    // Always respond with the same generic success message whether or not
    // the email exists — this prevents attackers from using this form to
    // discover which email addresses are registered.
    $genericResponse = ['success' => true, 'message' => 'If that email is registered, a password reset link has been sent.'];

    if (!$user) {
        echo json_encode($genericResponse);
        exit;
    }

    // Invalidate any older unused tokens for this user
    $pdo->prepare("UPDATE password_resets SET used = 1 WHERE user_id = :uid AND used = 0")->execute(['uid' => $user['id']]);

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $expiresAt = (new DateTimeImmutable('now'))->modify('+30 minutes');

    $ins = $pdo->prepare(
        "INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (:uid, :hash, :expires)"
    );
    $ins->execute([
        'uid'     => $user['id'],
        'hash'    => $tokenHash,
        'expires' => $expiresAt->format('Y-m-d H:i:s'),
    ]);

    try {
        require_once __DIR__ . '/../includes/Mailer.php';
        $resetLink = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
            . $_SERVER['HTTP_HOST'] . getWebRoot() . '/reset_password.php?token=' . $token;

        $body = sprintf(
            '<p>Hi %s,</p><p>We received a request to reset your password. Click the button below to choose a new one. This link expires in 30 minutes.</p>
             <p style="text-align:center;margin:24px 0;"><a href="%s" style="background:#f59e0b;color:#111827;font-weight:800;padding:12px 28px;border-radius:8px;text-decoration:none;display:inline-block;">Reset Password</a></p>
             <p style="color:#94a3b8;font-size:12px;">If you didn\'t request this, you can safely ignore this email.</p>',
            htmlspecialchars($user['name']),
            htmlspecialchars($resetLink)
        );
        Mailer::send($user['email'], $user['name'], 'Reset Your Password — Vehicle For You', Mailer::wrap('Reset Your Password', $body));
    } catch (Throwable $e) {
        // Email is best-effort only.
    }

    echo json_encode($genericResponse);
    exit;
}

if ($action === 'reset') {
    $token = trim($_POST['token'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';

    if ($token === '') {
        echo json_encode(['error' => 'Invalid or missing reset token.']);
        exit;
    }
    if (strlen($password) < 6) {
        echo json_encode(['error' => 'Password must be at least 6 characters.']);
        exit;
    }
    if ($password !== $confirm) {
        echo json_encode(['error' => 'Passwords do not match.']);
        exit;
    }

    $tokenHash = hash('sha256', $token);
    $stmt = $pdo->prepare(
        "SELECT * FROM password_resets WHERE token_hash = :hash AND used = 0 AND expires_at > NOW() LIMIT 1"
    );
    $stmt->execute(['hash' => $tokenHash]);
    $reset = $stmt->fetch();

    if (!$reset) {
        echo json_encode(['error' => 'This reset link is invalid or has expired. Please request a new one.']);
        exit;
    }

    $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $pdo->prepare("UPDATE users SET password_hash = :hash WHERE id = :id")
        ->execute(['hash' => $newHash, 'id' => $reset['user_id']]);
    $pdo->prepare("UPDATE password_resets SET used = 1 WHERE id = :id")
        ->execute(['id' => $reset['id']]);

    echo json_encode(['success' => true, 'message' => 'Your password has been reset. You can now log in.']);
    exit;
}

echo json_encode(['error' => 'Unknown action.']);
