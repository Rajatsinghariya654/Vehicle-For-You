<?php
/**
 * ajax/auth.php
 * Handles: login, register, logout for normal users
 * POST body: action=login|register|logout
 */

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';

function getSettingValue(PDO $pdo, string $key, $default)
{
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :k LIMIT 1');
        $stmt->execute(['k' => $key]);
        $value = $stmt->fetchColumn();
        return $value !== false ? $value : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function parseRentalDateTime(?string $value): ?DateTimeImmutable
{
    if (!$value) {
        return null;
    }

    try {
        return new DateTimeImmutable($value);
    } catch (Throwable $e) {
        return null;
    }
}

$action = $_POST['action'] ?? '';

// ---- LOGOUT ----
if ($action === 'logout') {
    session_destroy();
    echo json_encode(['success' => true]);
    exit;
}

// ---- REGISTER ----
if ($action === 'register') {
    $name     = trim($_POST['name']     ?? '');
    $email    = trim($_POST['email']    ?? '');
    $phone    = trim($_POST['phone']    ?? '');
    $city     = trim($_POST['city']     ?? '');
    $password = $_POST['password']      ?? '';
    $confirm  = $_POST['confirm']       ?? '';

    // Validation
    if (!$name || !$email || !$password) {
        echo json_encode(['error' => 'Name, email and password are required.']); exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['error' => 'Invalid email address.']); exit;
    }
    if (strlen($password) < 6) {
        echo json_encode(['error' => 'Password must be at least 6 characters.']); exit;
    }
    if ($password !== $confirm) {
        echo json_encode(['error' => 'Passwords do not match.']); exit;
    }

    $pdo = getDbConnection();

    // Check duplicate
    if (User::findByEmail($pdo, $email)) {
        echo json_encode(['error' => 'An account with this email already exists.']); exit;
    }

    $id = User::create($pdo, $name, $email, $phone, $city, $password);

    $_SESSION['user_id']   = $id;
    $_SESSION['user_name'] = $name;
    $_SESSION['user_email']= $email;
    $_SESSION['user_avatar']= null;

    try {
        require_once __DIR__ . '/../includes/Mailer.php';
        $body = sprintf(
            '<p>Hi %s,</p><p>Welcome to <strong>Vehicle For You</strong> — your account has been created successfully!</p><p>You can now browse our fleet, book vehicles, and become a member for exclusive rental discounts.</p>',
            htmlspecialchars($name)
        );
        Mailer::send($email, $name, 'Welcome to Vehicle For You!', Mailer::wrap('Welcome aboard, ' . $name . '!', $body));
    } catch (Throwable $e) {
        // Email is best-effort only.
    }

    echo json_encode(['success' => true, 'name' => $name]);
    exit;
}

// ---- LOGIN ----
if ($action === 'login') {
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';

    if (!$email || !$password) {
        echo json_encode(['error' => 'Email and password are required.']); exit;
    }

    $pdo = getDbConnection();

    require_once __DIR__ . '/../includes/RateLimiter.php';
    $blockedMessage = RateLimiter::check($pdo, 'user');
    if ($blockedMessage) {
        http_response_code(429);
        echo json_encode(['error' => $blockedMessage]);
        exit;
    }

    $row = User::findByEmail($pdo, $email);

    if (!$row || !User::verifyPassword($password, $row['password_hash'])) {
        RateLimiter::recordFailure($pdo, 'user');
        echo json_encode(['error' => 'Invalid email or password.']); exit;
    }

    RateLimiter::clear($pdo, 'user');

    $_SESSION['user_id']   = $row['id'];
    $_SESSION['user_name'] = $row['name'];
    $_SESSION['user_email']= $row['email'];
    $_SESSION['user_avatar']= $row['profile_pic'] ?? null;

    // One-time login notice for overdue rentals.
    $noticeStmt = $pdo->prepare(
        "SELECT r.days, r.hours, r.minutes, r.rent_per_day, r.booked_at, r.pickup_datetime, r.return_datetime, v.brand, v.model
         FROM rentals r
         JOIN vehicles v ON v.id = r.vehicle_id
         WHERE r.user_id = :uid AND r.status = 'confirmed'
         ORDER BY r.booked_at DESC"
    );
    $noticeStmt->execute(['uid' => $row['id']]);

    $now = new DateTimeImmutable('now');
    $multiplier = (float) getSettingValue($pdo, 'late_fee_multiplier', 0.25);
    $fixedFee   = (float) getSettingValue($pdo, 'late_fee_fixed', 500);
    $overdueRentals = [];
    $extraCharges = 0.0;
    $logLines = [];

    foreach ($noticeStmt->fetchAll() as $rental) {
        $startAt = parseRentalDateTime($rental['pickup_datetime'] ?? null) ?? new DateTimeImmutable($rental['booked_at']);
        $dueAt   = parseRentalDateTime($rental['return_datetime'] ?? null);
        if (!$dueAt) {
            $dueAt = $startAt;
            if (!empty($rental['days'])) {
                $dueAt = $dueAt->modify('+' . (int) $rental['days'] . ' days');
            }
            if (!empty($rental['hours'])) {
                $dueAt = $dueAt->modify('+' . (int) $rental['hours'] . ' hours');
            }
            if (!empty($rental['minutes'])) {
                $dueAt = $dueAt->modify('+' . (int) $rental['minutes'] . ' minutes');
            }
        }

        if ($dueAt >= $now) {
            continue;
        }

        $overdueSeconds = max(1, $now->getTimestamp() - $dueAt->getTimestamp());
        $baseOverdueCharges = ceil($overdueSeconds / 3600) * ((float) $rental['rent_per_day'] / 24.0);
        $charge = ($baseOverdueCharges * $multiplier) + $fixedFee;

        // Format overdue duration
        $overdueText = "";
        $odDays = floor($overdueSeconds / 86400);
        $odHours = floor(($overdueSeconds % 86400) / 3600);
        $odMins = floor(($overdueSeconds % 3600) / 60);
        if ($odDays > 0) {
            $overdueText .= $odDays . ' day' . ($odDays > 1 ? 's' : '') . ' ';
        }
        if ($odHours > 0) {
            $overdueText .= $odHours . ' hr' . ($odHours > 1 ? 's' : '') . ' ';
        }
        if ($odMins > 0 || empty($overdueText)) {
            $overdueText .= $odMins . ' min' . ($odMins > 1 ? 's' : '') . ' ';
        }
        $overdueText = trim($overdueText);

        $overdueRentals[] = [
            'vehicle'      => $rental['brand'] . ' ' . $rental['model'],
            'overdueDays'  => $overdueText,
            'extraCharge'  => $charge,
        ];
        $extraCharges += $charge;

        $logLines[] = sprintf(
            '[%s] Overdue warning for %s %s. Due %s, overdue %s, estimated fine ₹%s',
            $now->format('Y-m-d H:i:s'),
            $rental['brand'],
            $rental['model'],
            $dueAt->format('Y-m-d H:i:s'),
            $overdueText,
            number_format($charge, 2)
        );
    }

    if ($overdueRentals) {
        $_SESSION['login_notice'] = [
            'title' => 'Return vehicle reminder',
            'message' => 'Your rental time has ended. Please return the vehicle(s) as soon as possible.',
            'extraCharges' => $extraCharges,
            'items' => $overdueRentals,
        ];

        $logFile = __DIR__ . '/../email_logs.txt';
        $logEntry = implode(PHP_EOL, $logLines) . PHP_EOL;
        @file_put_contents($logFile, $logEntry, FILE_APPEND);

        // Real email reminder (best-effort; site keeps working if mail isn't configured yet)
        try {
            require_once __DIR__ . '/../includes/Mailer.php';
            $itemsHtml = '';
            foreach ($overdueRentals as $item) {
                $itemsHtml .= sprintf(
                    '<li style="margin-bottom:6px;"><strong>%s</strong> — overdue by %s (estimated fine: ₹%s)</li>',
                    htmlspecialchars($item['vehicle']),
                    htmlspecialchars($item['overdueDays']),
                    number_format($item['extraCharge'], 2)
                );
            }
            $body = sprintf(
                '<p>Hi %s,</p><p>Your rental time has ended for the following vehicle(s). Please return them as soon as possible to avoid further late fees:</p><ul>%s</ul><p>Total estimated fine so far: <strong>₹%s</strong></p>',
                htmlspecialchars($row['name']),
                $itemsHtml,
                number_format($extraCharges, 2)
            );
            Mailer::send($row['email'], $row['name'], 'Vehicle Return Reminder — Vehicle For You', Mailer::wrap('Return Reminder', $body));
        } catch (Throwable $e) {
            // Email is best-effort only.
        }
    } else {
        unset($_SESSION['login_notice']);
    }

    require_once __DIR__ . '/../includes/path_helper.php';
    $redirect = $_SESSION['redirect_after_login'] ?? (getWebRoot() . '/');
    unset($_SESSION['redirect_after_login']);

    echo json_encode(['success' => true, 'name' => $row['name'], 'redirect' => $redirect]);
    exit;
}

echo json_encode(['error' => 'Unknown action.']);
