<?php
/**
 * ajax/book.php
 * Returns receipt data AND saves confirmed booking to rentals table.
 * Requires user to be logged in.
 */

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/VehicleFactory.php';

function parsePickupDateTime(string $value): ?DateTimeImmutable
{
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s'] as $format) {
        $dateTime = DateTimeImmutable::createFromFormat($format, $value);
        if ($dateTime instanceof DateTimeImmutable) {
            $errors = DateTimeImmutable::getLastErrors();
            if (($errors['warning_count'] ?? 0) === 0 && ($errors['error_count'] ?? 0) === 0) {
                return $dateTime;
            }
        }
    }

    return null;
}

/**
 * Real-time availability: a vehicle is booked for a date range if any
 * OTHER confirmed rental on it overlaps the requested pickup->return window.
 * Two ranges [aStart,aEnd) and [bStart,bEnd) overlap when aStart < bEnd AND aEnd > bStart.
 */
function vehicleHasOverlappingBooking(PDO $pdo, int $vehicleId, DateTimeImmutable $pickupAt, DateTimeImmutable $returnAt): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM rentals
         WHERE vehicle_id = :vid
           AND status = 'confirmed'
           AND pickup_datetime IS NOT NULL
           AND return_datetime IS NOT NULL
           AND pickup_datetime < :returnAt
           AND return_datetime > :pickupAt"
    );
    $stmt->execute([
        'vid'       => $vehicleId,
        'returnAt'  => $returnAt->format('Y-m-d H:i:s'),
        'pickupAt'  => $pickupAt->format('Y-m-d H:i:s'),
    ]);

    return (int) $stmt->fetchColumn() > 0;
}

// Auth check
if (empty($_SESSION['user_id'])) {
    echo json_encode(['error' => 'not_logged_in', 'message' => 'Please log in to book a vehicle.']);
    exit;
}

$id      = filter_input(INPUT_GET, 'id',      FILTER_VALIDATE_INT);
$days    = filter_input(INPUT_GET, 'days',    FILTER_VALIDATE_INT);
$hours   = filter_input(INPUT_GET, 'hours',   FILTER_VALIDATE_INT);
$minutes = filter_input(INPUT_GET, 'minutes', FILTER_VALIDATE_INT);
$pickupRaw = trim((string) ($_GET['pickup_datetime'] ?? ''));

if ($days === null || $days === false) $days = 0;
if ($hours === null || $hours === false) $hours = 0;
if ($minutes === null || $minutes === false) $minutes = 0;

if (!$id || ($days === 0 && $hours === 0 && $minutes === 0) || $days < 0 || $hours < 0 || $minutes < 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid vehicle id or duration.']);
    exit;
}

$pickupAt = $pickupRaw !== '' ? parsePickupDateTime($pickupRaw) : null;
if (!$pickupAt) {
    http_response_code(400);
    echo json_encode(['error' => 'Please choose a valid pickup date and time.']);
    exit;
}

$now = new DateTimeImmutable('now');
if ($pickupAt <= $now) {
    http_response_code(400);
    echo json_encode(['error' => 'Pickup time must be in the future.']);
    exit;
}

$pdo  = getDbConnection();
$stmt = $pdo->prepare("SELECT * FROM vehicles WHERE id = :id");
$stmt->execute(['id' => $id]);
$row  = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    echo json_encode(['error' => 'Vehicle not found.']);
    exit;
}

if (!$row['is_available']) {
    echo json_encode(['error' => 'This vehicle is currently not available.']);
    exit;
}

$vehicle    = VehicleFactory::createFromRow($row);
$rentPerDay = $vehicle->rentPerDay();
$total      = $vehicle->calculateRent($days, $hours, $minutes);

// Discount is membership-based by default (active, paid members get their
// plan's discount_pct). A valid coupon code can further improve this — we
// always take the BETTER of the two (not stacked), and the coupon is
// re-validated here server-side regardless of what the client claims.
$discountPct = 0;
$memberStmt = $pdo->prepare(
    "SELECT p.discount_pct FROM memberships m
     JOIN membership_plans p ON p.id = m.plan_id
     WHERE m.user_id = :uid AND m.payment_status = 'paid' AND m.expires_at > NOW()
     ORDER BY p.discount_pct DESC LIMIT 1"
);
$memberStmt->execute(['uid' => $_SESSION['user_id']]);
$memberDiscount = $memberStmt->fetchColumn();
if ($memberDiscount !== false) {
    $discountPct = (int) $memberDiscount;
}

$couponCode = trim((string) ($_GET['coupon_code'] ?? ''));
$couponResult = null; // null = not attempted, else ['valid'=>bool,'message'=>...,'discountPct'=>int]
if ($couponCode !== '') {
    $couponStmt = $pdo->prepare(
        "SELECT * FROM member_perks
         WHERE perk_type = 'voucher' AND is_active = 1
           AND coupon_code = :code
           AND (valid_until IS NULL OR valid_until >= CURDATE())
         LIMIT 1"
    );
    $couponStmt->execute(['code' => $couponCode]);
    $coupon = $couponStmt->fetch();

    if (!$coupon) {
        $couponResult = ['valid' => false, 'message' => 'Invalid or expired coupon code.'];
    } else {
        $couponPct = (int) $coupon['discount_pct'];
        if ($couponPct > $discountPct) {
            $discountPct = $couponPct;
            $couponResult = ['valid' => true, 'message' => "Coupon applied: {$couponPct}% off!", 'discountPct' => $couponPct];
        } else {
            $couponResult = [
                'valid' => true,
                'message' => $discountPct > 0
                    ? "Your membership discount ({$discountPct}%) is already better than this coupon."
                    : "Coupon applied: {$couponPct}% off!",
                'discountPct' => $couponPct,
            ];
        }
    }
}

$final = method_exists($vehicle, 'applyDiscount')
    ? $vehicle->applyDiscount($total, $discountPct)
    : $total - ($total * ($discountPct / 100));

$interval = new DateInterval(sprintf('P%dDT%dH%dM', $days, $hours, $minutes));
$returnAt = $pickupAt->add($interval);

$hasGps  = $vehicle instanceof GPSTrackable;
$gpsText = $hasGps && method_exists($vehicle, 'getCurrentLocation')
    ? $vehicle->getCurrentLocation()
    : "Not available for this vehicle";

// ---- Real-time availability: block overlapping dates for this vehicle ----
if (vehicleHasOverlappingBooking($pdo, $id, $pickupAt, $returnAt)) {
    echo json_encode([
        'error'   => 'not_available_for_dates',
        'message' => 'This vehicle is already booked for part of your selected time window. Please choose different dates or another vehicle.',
    ]);
    exit;
}

// ---- Save booking ----
$confirm = filter_input(INPUT_GET, 'confirm', FILTER_VALIDATE_BOOLEAN);
$paymentStatusOut = null;
if ($confirm) {
    // Payment method: COD (pay in cash at pickup) or UPI (manual transaction id)
    $paymentMethod = strtoupper(trim((string) ($_GET['payment_method'] ?? 'COD')));
    if (!in_array($paymentMethod, ['COD', 'UPI'], true)) {
        $paymentMethod = 'COD';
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
        $transactionId = null; // COD never has a transaction id
        $paymentStatus = 'unpaid';
    }
    $paymentStatusOut = $paymentStatus;

    // Re-check overlap right before insert to close the race-condition window
    // between the preview call and the confirm call.
    if (vehicleHasOverlappingBooking($pdo, $id, $pickupAt, $returnAt)) {
        echo json_encode([
            'error'   => 'not_available_for_dates',
            'message' => 'Sorry, this vehicle was just booked for these dates by someone else. Please pick different dates.',
        ]);
        exit;
    }

    $ins = $pdo->prepare(
        "INSERT INTO rentals
            (user_id, vehicle_id, days, hours, minutes, rent_per_day, total_amount, discount_pct, final_amount,
             pickup_datetime, return_datetime, returned_at, fine_amount, status,
             payment_method, transaction_id, payment_status, coupon_code)
         VALUES
            (:uid, :vid, :days, :hours, :minutes, :rpd, :total, :disc, :final,
             :pickup, :return, NULL, 0.00, 'confirmed',
             :pmethod, :txn, :pstatus, :coupon)"
    );
    $ins->execute([
        'uid'     => $_SESSION['user_id'],
        'vid'     => $id,
        'days'    => $days,
        'hours'   => $hours,
        'minutes' => $minutes,
        'rpd'     => round($rentPerDay, 2),
        'total'   => round($total, 2),
        'disc'    => $discountPct,
        'final'   => round($final, 2),
        'pickup'  => $pickupAt->format('Y-m-d H:i:s'),
        'return'  => $returnAt->format('Y-m-d H:i:s'),
        'pmethod' => $paymentMethod,
        'txn'     => $transactionId,
        'pstatus' => $paymentStatus,
        'coupon'  => ($couponResult && $couponResult['valid'] && $couponResult['discountPct'] === $discountPct && $discountPct > 0) ? $couponCode : null,
    ]);

    $rentalId = (int) $pdo->lastInsertId();
    try {
        $durationText = trim(
            ($days > 0 ? $days . ' day' . ($days > 1 ? 's' : '') . ' ' : '') .
            ($hours > 0 ? $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ' : '') .
            ($minutes > 0 ? $minutes . ' minute' . ($minutes > 1 ? 's' : '') : '')
        );

        $notification = $pdo->prepare(
            "INSERT INTO admin_notifications (type, title, message, rental_id)
             VALUES (:type, :title, :message, :rid)"
        );

        if ($paymentMethod === 'UPI') {
            $notification->execute([
                'type'    => 'payment',
                'title'   => 'UPI payment awaiting verification',
                'message' => sprintf(
                    '%s %s booked by user #%d for %s (starting %s). UPI transaction ID: %s — please verify and confirm.',
                    $vehicle->getBrand(),
                    $vehicle->getModel(),
                    (int) $_SESSION['user_id'],
                    $durationText,
                    $pickupAt->format('d M Y, h:i A'),
                    $transactionId
                ),
                'rid'     => $rentalId,
            ]);
        } else {
            $notification->execute([
                'type'    => 'booking',
                'title'   => 'New booking confirmed (Cash on Delivery)',
                'message' => sprintf(
                    '%s %s was booked for %s starting %s and ending %s. Payment: Cash on Delivery — mark as deposited once received.',
                    $vehicle->getBrand(),
                    $vehicle->getModel(),
                    $durationText,
                    $pickupAt->format('d M Y, h:i A'),
                    $returnAt->format('d M Y, h:i A')
                ),
                'rid'     => $rentalId,
            ]);
        }
    } catch (Throwable $e) {
        // Notification logging is best-effort only.
    }

    try {
        require_once __DIR__ . '/../includes/Mailer.php';
        $userStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :id');
        $userStmt->execute(['id' => $_SESSION['user_id']]);
        $bookingUser = $userStmt->fetch();

        if ($bookingUser) {
            $paymentLine = $paymentMethod === 'UPI'
                ? 'Payment: UPI (transaction ID awaiting verification by our team).'
                : 'Payment: Cash on Delivery — please keep the exact amount ready at pickup.';

            $body = sprintf(
                '<p>Hi %s,</p><p>Your booking is confirmed! Here are the details:</p>
                 <table style="width:100%%;border-collapse:collapse;margin:12px 0;">
                   <tr><td style="padding:6px 0;color:#64748b;">Vehicle</td><td style="padding:6px 0;font-weight:700;">%s %s</td></tr>
                   <tr><td style="padding:6px 0;color:#64748b;">Pickup</td><td style="padding:6px 0;font-weight:700;">%s</td></tr>
                   <tr><td style="padding:6px 0;color:#64748b;">Return</td><td style="padding:6px 0;font-weight:700;">%s</td></tr>
                   <tr><td style="padding:6px 0;color:#64748b;">Amount Payable</td><td style="padding:6px 0;font-weight:700;">₹%s</td></tr>
                 </table>
                 <p>%s</p>',
                htmlspecialchars($bookingUser['name']),
                htmlspecialchars($vehicle->getBrand()),
                htmlspecialchars($vehicle->getModel()),
                $pickupAt->format('d M Y, h:i A'),
                $returnAt->format('d M Y, h:i A'),
                number_format($final, 2),
                $paymentLine
            );
            Mailer::send($bookingUser['email'], $bookingUser['name'], 'Booking Confirmed — Vehicle For You', Mailer::wrap('Booking Confirmed!', $body));
        }
    } catch (Throwable $e) {
        // Email is best-effort only.
    }
}

echo json_encode([
    'brand'       => $vehicle->getBrand(),
    'model'       => $vehicle->getModel(),
    'regNumber'   => $vehicle->getRegNumber(),
    'type'        => $vehicle->getType(),
    'tier'        => $vehicle->getTier(),
    'days'        => $days,
    'hours'       => $hours,
    'minutes'     => $minutes,
    'pickupDatetime' => $pickupAt->format('Y-m-d\TH:i'),
    'returnDatetime' => $returnAt->format('Y-m-d\TH:i'),
    'pickupLabel' => $pickupAt->format('d M Y, h:i A'),
    'returnLabel' => $returnAt->format('d M Y, h:i A'),
    'rentPerDay'  => round($rentPerDay, 2),
    'total'       => round($total, 2),
    'discountPct' => $discountPct,
    'coupon' => $couponResult,
    'final'       => round($final, 2),
    'hasGps'      => $hasGps,
    'gpsText'     => $gpsText,
    'paymentStatus' => $paymentStatusOut,
]);
