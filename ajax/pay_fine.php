<?php
/**
 * ajax/pay_fine.php
 * Lets a logged-in user submit a UPI transaction ID to pay the fine on
 * one of their own completed rentals. Fine payments are UPI-only.
 */

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/Csrf.php';
Csrf::verify();

if (empty($_SESSION['user_id'])) {
    echo json_encode(['error' => 'not_logged_in', 'message' => 'Please log in to pay your fine.']);
    exit;
}

$rentalId = filter_input(INPUT_POST, 'rental_id', FILTER_VALIDATE_INT);
$transactionId = trim((string) ($_POST['transaction_id'] ?? ''));

if (!$rentalId) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid rental.']);
    exit;
}

if ($transactionId === '' || strlen($transactionId) < 4) {
    http_response_code(400);
    echo json_encode(['error' => 'Please enter a valid UPI transaction ID (min 4 characters).']);
    exit;
}

$pdo = getDbConnection();

$stmt = $pdo->prepare(
    "SELECT r.*, u.name AS uname, v.brand, v.model
     FROM rentals r
     JOIN users u ON u.id = r.user_id
     JOIN vehicles v ON v.id = r.vehicle_id
     WHERE r.id = :id AND r.user_id = :uid LIMIT 1"
);
$stmt->execute(['id' => $rentalId, 'uid' => $_SESSION['user_id']]);
$rental = $stmt->fetch();

if (!$rental) {
    http_response_code(404);
    echo json_encode(['error' => 'Rental not found.']);
    exit;
}

if ($rental['status'] !== 'completed' || (float) $rental['fine_amount'] <= 0) {
    echo json_encode(['error' => 'There is no fine to pay on this rental.']);
    exit;
}

if ($rental['fine_payment_status'] === 'paid') {
    echo json_encode(['error' => 'This fine has already been paid.']);
    exit;
}

if ($rental['fine_payment_status'] === 'pending_verification') {
    echo json_encode(['error' => 'Your fine payment is already awaiting verification. Please wait for our team to confirm it.']);
    exit;
}

$update = $pdo->prepare(
    "UPDATE rentals
     SET fine_transaction_id = :txn, fine_payment_status = 'pending_verification'
     WHERE id = :id"
);
$update->execute(['txn' => $transactionId, 'id' => $rentalId]);

try {
    $note = $pdo->prepare(
        "INSERT INTO admin_notifications (type, title, message, rental_id)
         VALUES ('payment', :title, :message, :rid)"
    );
    $note->execute([
        'title'   => 'Fine payment awaiting verification',
        'message' => sprintf(
            '%s paid the ₹%s late fine for %s %s via UPI. Transaction ID: %s — please verify and confirm.',
            $rental['uname'],
            number_format((float) $rental['fine_amount'], 0),
            $rental['brand'],
            $rental['model'],
            $transactionId
        ),
        'rid'     => $rentalId,
    ]);
} catch (Throwable $e) {
    // Notification logging is best-effort only.
}

echo json_encode(['success' => true, 'message' => 'Fine payment submitted. Awaiting verification.']);
