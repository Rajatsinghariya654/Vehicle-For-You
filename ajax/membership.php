<?php
/**
 * ajax/membership.php
 * Purchases a membership plan for the logged-in user (COD or manual UPI).
 */

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';

if (empty($_SESSION['user_id'])) {
    echo json_encode(['error' => 'not_logged_in', 'message' => 'Please log in to purchase a membership.']);
    exit;
}

$pdo = getDbConnection();

$planId = filter_input(INPUT_GET, 'plan_id', FILTER_VALIDATE_INT);
if (!$planId) {
    http_response_code(400);
    echo json_encode(['error' => 'Please choose a valid membership plan.']);
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM membership_plans WHERE id = :id AND is_active = 1 LIMIT 1");
$stmt->execute(['id' => $planId]);
$plan = $stmt->fetch();

if (!$plan) {
    http_response_code(404);
    echo json_encode(['error' => 'This membership plan is not available.']);
    exit;
}

// Does the user already have an active (paid, unexpired) membership?
$active = $pdo->prepare(
    "SELECT m.*, p.name AS plan_name FROM memberships m
     JOIN membership_plans p ON p.id = m.plan_id
     WHERE m.user_id = :uid AND m.payment_status = 'paid' AND m.expires_at > NOW()
     ORDER BY m.expires_at DESC LIMIT 1"
);
$active->execute(['uid' => $_SESSION['user_id']]);
$activeMembership = $active->fetch();

$confirm = filter_input(INPUT_GET, 'confirm', FILTER_VALIDATE_BOOLEAN);

if (!$confirm) {
    // Preview only
    echo json_encode([
        'planId'          => (int) $plan['id'],
        'planName'        => $plan['name'],
        'price'           => (float) $plan['price'],
        'durationDays'    => (int) $plan['duration_days'],
        'discountPct'     => (int) $plan['discount_pct'],
        'hasActiveMembership' => (bool) $activeMembership,
        'activePlanName'  => $activeMembership['plan_name'] ?? null,
        'activeExpiresAt' => $activeMembership['expires_at'] ?? null,
    ]);
    exit;
}

if ($activeMembership) {
    echo json_encode([
        'error'   => 'already_member',
        'message' => sprintf(
            'You already have an active %s membership until %s.',
            $activeMembership['plan_name'],
            (new DateTimeImmutable($activeMembership['expires_at']))->format('d M Y')
        ),
    ]);
    exit;
}

$paymentMethod = strtoupper(trim((string) ($_GET['payment_method'] ?? 'UPI')));
if (!in_array($paymentMethod, ['COD', 'UPI'], true)) {
    $paymentMethod = 'UPI';
}

$transactionId = trim((string) ($_GET['transaction_id'] ?? ''));
if ($paymentMethod === 'UPI') {
    if ($transactionId === '' || strlen($transactionId) < 4) {
        http_response_code(400);
        echo json_encode(['error' => 'Please enter a valid UPI transaction ID (min 4 characters).']);
        exit;
    }
    $paymentStatus = 'pending_verification';
} else {
    $transactionId = null;
    $paymentStatus = 'unpaid';
}

$purchasedAt = new DateTimeImmutable('now');
$expiresAt   = $purchasedAt->modify('+' . (int) $plan['duration_days'] . ' days');

$ins = $pdo->prepare(
    "INSERT INTO memberships
        (user_id, plan_id, purchased_at, expires_at, payment_method, transaction_id, payment_status)
     VALUES
        (:uid, :pid, :purchased, :expires, :pmethod, :txn, :pstatus)"
);
$ins->execute([
    'uid'       => $_SESSION['user_id'],
    'pid'       => $plan['id'],
    'purchased' => $purchasedAt->format('Y-m-d H:i:s'),
    'expires'   => $expiresAt->format('Y-m-d H:i:s'),
    'pmethod'   => $paymentMethod,
    'txn'       => $transactionId,
    'pstatus'   => $paymentStatus,
]);

$membershipId = (int) $pdo->lastInsertId();

try {
    $userStmt = $pdo->prepare("SELECT name FROM users WHERE id = :id");
    $userStmt->execute(['id' => $_SESSION['user_id']]);
    $userName = $userStmt->fetchColumn() ?: ('user #' . $_SESSION['user_id']);

    $note = $pdo->prepare(
        "INSERT INTO admin_notifications (type, title, message)
         VALUES (:type, :title, :message)"
    );

    if ($paymentMethod === 'UPI') {
        $note->execute([
            'type'    => 'payment',
            'title'   => 'Membership payment awaiting verification',
            'message' => sprintf(
                '%s purchased the "%s" membership (₹%s) via UPI. Transaction ID: %s — please verify and confirm.',
                $userName,
                $plan['name'],
                number_format((float) $plan['price'], 0),
                $transactionId
            ),
        ]);
    } else {
        $note->execute([
            'type'    => 'booking',
            'title'   => 'New membership purchased (Cash on Delivery)',
            'message' => sprintf(
                '%s purchased the "%s" membership (₹%s). Payment: Cash on Delivery — mark as deposited once received.',
                $userName,
                $plan['name'],
                number_format((float) $plan['price'], 0)
            ),
        ]);
    }
} catch (Throwable $e) {
    // Notification logging is best-effort only.
}

echo json_encode([
    'success'      => true,
    'membershipId' => $membershipId,
    'planName'     => $plan['name'],
    'expiresAt'    => $expiresAt->format('Y-m-d\TH:i:s'),
    'paymentStatus'=> $paymentStatus,
]);
