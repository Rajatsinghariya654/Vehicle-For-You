<?php
/**
 * admin/export_csv.php?type=rentals|users|memberships
 * Streams a CSV download of the requested dataset.
 */

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../includes/admin_auth_check.php';
require_once __DIR__ . '/../config/database.php';

$pdo = getDbConnection();
$type = $_GET['type'] ?? 'rentals';

header('Content-Type: text/csv; charset=utf-8');

$out = fopen('php://output', 'w');
// UTF-8 BOM so Excel opens ₹ and special characters correctly
fwrite($out, "\xEF\xBB\xBF");

if ($type === 'users') {
    header('Content-Disposition: attachment; filename="users-' . date('Y-m-d') . '.csv"');
    fputcsv($out, ['ID', 'Name', 'Email', 'Phone', 'City', 'Total Bookings', 'Joined On']);

    $rows = $pdo->query(
        "SELECT u.*, COUNT(r.id) AS total_bookings
         FROM users u LEFT JOIN rentals r ON r.user_id = u.id
         GROUP BY u.id ORDER BY u.created_at DESC"
    )->fetchAll();

    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'], $r['name'], $r['email'], $r['phone'], $r['city'],
            $r['total_bookings'], date('Y-m-d', strtotime($r['created_at'])),
        ]);
    }
} elseif ($type === 'memberships') {
    header('Content-Disposition: attachment; filename="memberships-' . date('Y-m-d') . '.csv"');
    fputcsv($out, ['ID', 'User', 'Email', 'Plan', 'Purchased On', 'Expires On', 'Payment Method', 'Payment Status', 'Price']);

    $rows = $pdo->query(
        "SELECT m.*, p.name AS plan_name, p.price, u.name AS user_name, u.email AS user_email
         FROM memberships m
         JOIN membership_plans p ON p.id = m.plan_id
         JOIN users u ON u.id = m.user_id
         ORDER BY m.purchased_at DESC"
    )->fetchAll();

    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'], $r['user_name'], $r['user_email'], $r['plan_name'],
            date('Y-m-d', strtotime($r['purchased_at'])), date('Y-m-d', strtotime($r['expires_at'])),
            $r['payment_method'], $r['payment_status'], $r['price'],
        ]);
    }
} else {
    header('Content-Disposition: attachment; filename="rentals-' . date('Y-m-d') . '.csv"');
    fputcsv($out, [
        'ID', 'Customer', 'Email', 'Vehicle', 'Reg Number', 'Days', 'Hours', 'Minutes',
        'Rent/Day', 'Total', 'Discount %', 'Final Amount', 'Fine', 'Pickup', 'Return',
        'Status', 'Payment Method', 'Payment Status', 'Transaction ID', 'Booked On',
    ]);

    $rows = $pdo->query(
        "SELECT r.*, u.name AS user_name, u.email AS user_email, v.brand, v.model, v.reg_number
         FROM rentals r
         JOIN users u ON u.id = r.user_id
         JOIN vehicles v ON v.id = r.vehicle_id
         ORDER BY r.booked_at DESC"
    )->fetchAll();

    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'], $r['user_name'], $r['user_email'],
            $r['brand'] . ' ' . $r['model'], $r['reg_number'],
            $r['days'], $r['hours'], $r['minutes'],
            $r['rent_per_day'], $r['total_amount'], $r['discount_pct'], $r['final_amount'], $r['fine_amount'],
            $r['pickup_datetime'] ?: '', $r['return_datetime'] ?: '',
            $r['status'], $r['payment_method'], $r['payment_status'], $r['transaction_id'] ?: '',
            $r['booked_at'],
        ]);
    }
}

fclose($out);
exit;
