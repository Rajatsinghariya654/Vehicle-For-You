<?php
/**
 * ajax/cancel_booking.php
 * Lets a logged-in user cancel one of their own 'confirmed' rentals,
 * as long as the pickup time hasn't already passed.
 */

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/Csrf.php';
Csrf::verify();

if (empty($_SESSION['user_id'])) {
    echo json_encode(['error' => 'not_logged_in', 'message' => 'Please log in.']);
    exit;
}

$rentalId = filter_input(INPUT_POST, 'rental_id', FILTER_VALIDATE_INT);
if (!$rentalId) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid rental.']);
    exit;
}

$pdo = getDbConnection();

$stmt = $pdo->prepare(
    "SELECT r.*, v.brand, v.model FROM rentals r
     JOIN vehicles v ON v.id = r.vehicle_id
     WHERE r.id = :id AND r.user_id = :uid LIMIT 1"
);
$stmt->execute(['id' => $rentalId, 'uid' => $_SESSION['user_id']]);
$rental = $stmt->fetch();

if (!$rental) {
    http_response_code(404);
    echo json_encode(['error' => 'Booking not found.']);
    exit;
}

if ($rental['status'] !== 'confirmed') {
    echo json_encode(['error' => 'Only upcoming confirmed bookings can be cancelled.']);
    exit;
}

// Don't allow cancelling once the pickup time has already passed
// (the vehicle may already be with the customer).
if (!empty($rental['pickup_datetime'])) {
    $pickupAt = new DateTimeImmutable($rental['pickup_datetime']);
    if ($pickupAt <= new DateTimeImmutable('now')) {
        echo json_encode(['error' => 'This booking\'s pickup time has already passed and can no longer be cancelled online. Please contact support.']);
        exit;
    }
}

$update = $pdo->prepare("UPDATE rentals SET status = 'cancelled' WHERE id = :id");
$update->execute(['id' => $rentalId]);

try {
    $note = $pdo->prepare(
        "INSERT INTO admin_notifications (type, title, message, rental_id)
         VALUES ('booking', 'Booking cancelled by customer', :message, :rid)"
    );
    $note->execute([
        'message' => sprintf('The booking for %s %s was cancelled by the customer.', $rental['brand'], $rental['model']),
        'rid'     => $rentalId,
    ]);
} catch (Throwable $e) {
    // Notification logging is best-effort only.
}

echo json_encode(['success' => true, 'message' => 'Your booking has been cancelled.']);
