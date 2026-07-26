<?php
/**
 * ajax/wishlist.php
 * Toggles a vehicle in/out of the logged-in user's wishlist.
 */

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/Csrf.php';
Csrf::verify();

if (empty($_SESSION['user_id'])) {
    echo json_encode(['error' => 'not_logged_in', 'message' => 'Please log in to save favorites.']);
    exit;
}

$vehicleId = filter_input(INPUT_POST, 'vehicle_id', FILTER_VALIDATE_INT);
if (!$vehicleId) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid vehicle.']);
    exit;
}

$pdo = getDbConnection();

$check = $pdo->prepare("SELECT id FROM wishlists WHERE user_id = :uid AND vehicle_id = :vid");
$check->execute(['uid' => $_SESSION['user_id'], 'vid' => $vehicleId]);
$existing = $check->fetch();

if ($existing) {
    $pdo->prepare("DELETE FROM wishlists WHERE id = :id")->execute(['id' => $existing['id']]);
    echo json_encode(['success' => true, 'wishlisted' => false]);
} else {
    $pdo->prepare("INSERT INTO wishlists (user_id, vehicle_id) VALUES (:uid, :vid)")
        ->execute(['uid' => $_SESSION['user_id'], 'vid' => $vehicleId]);
    echo json_encode(['success' => true, 'wishlisted' => true]);
}
