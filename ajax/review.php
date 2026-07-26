<?php
/**
 * ajax/review.php
 * Lets a user leave a 1-5 star review (once) on their own completed rental.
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
$rating   = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
$comment  = trim($_POST['comment'] ?? '');

if (!$rentalId || !$rating || $rating < 1 || $rating > 5) {
    http_response_code(400);
    echo json_encode(['error' => 'Please provide a valid rating (1-5 stars).']);
    exit;
}

$pdo = getDbConnection();

$stmt = $pdo->prepare(
    "SELECT * FROM rentals WHERE id = :id AND user_id = :uid AND status = 'completed' LIMIT 1"
);
$stmt->execute(['id' => $rentalId, 'uid' => $_SESSION['user_id']]);
$rental = $stmt->fetch();

if (!$rental) {
    echo json_encode(['error' => 'You can only review your own completed rentals.']);
    exit;
}

$existing = $pdo->prepare("SELECT id FROM reviews WHERE rental_id = :rid");
$existing->execute(['rid' => $rentalId]);
if ($existing->fetch()) {
    echo json_encode(['error' => 'You have already reviewed this rental.']);
    exit;
}

$ins = $pdo->prepare(
    "INSERT INTO reviews (user_id, vehicle_id, rental_id, rating, comment) VALUES (:uid, :vid, :rid, :rating, :comment)"
);
$ins->execute([
    'uid'     => $_SESSION['user_id'],
    'vid'     => $rental['vehicle_id'],
    'rid'     => $rentalId,
    'rating'  => $rating,
    'comment' => $comment !== '' ? $comment : null,
]);

echo json_encode(['success' => true, 'message' => 'Thank you for your review!']);
