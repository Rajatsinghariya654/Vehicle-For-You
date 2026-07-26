<?php
/**
 * invoice.php
 * Generates and streams a PDF invoice for one of the logged-in user's
 * own rentals.
 */

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/lib/fpdf.php';

function invoiceClean($text): string
{
    $converted = @iconv('UTF-8', 'windows-1252//TRANSLIT', (string) $text);
    return $converted !== false ? $converted : (string) $text;
}

$rentalId = filter_input(INPUT_GET, 'rental_id', FILTER_VALIDATE_INT);
if (!$rentalId) {
    http_response_code(400);
    die('Invalid rental.');
}

$pdo = getDbConnection();
$stmt = $pdo->prepare(
    "SELECT r.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone,
            v.brand, v.model, v.reg_number, v.vehicle_type
     FROM rentals r
     JOIN users u ON u.id = r.user_id
     JOIN vehicles v ON v.id = r.vehicle_id
     WHERE r.id = :id AND r.user_id = :uid LIMIT 1"
);
$stmt->execute(['id' => $rentalId, 'uid' => $_SESSION['user_id']]);
$rental = $stmt->fetch();

if (!$rental) {
    http_response_code(404);
    die('Invoice not found.');
}

class InvoicePDF extends FPDF
{
    public function header(): void
    {
        $this->SetFillColor(17, 24, 39);
        $this->Rect(0, 0, 210, 32, 'F');
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Helvetica', 'B', 20);
        $this->SetXY(15, 10);
        $this->Cell(0, 10, 'VEHICLE FOR YOU', 0, 1);
        $this->SetFont('Helvetica', '', 10);
        $this->SetXY(15, 20);
        $this->SetTextColor(245, 158, 11);
        $this->Cell(0, 6, 'Drive Your Dream', 0, 1);
        $this->SetTextColor(0, 0, 0);
        $this->SetY(40);
    }

    public function footer(): void
    {
        $this->SetY(-20);
        $this->SetFont('Helvetica', 'I', 8);
        $this->SetTextColor(148, 163, 184);
        $this->Cell(0, 10, 'Vehicle For You - This is a computer-generated invoice.', 0, 0, 'C');
    }
}

$pdf = new InvoicePDF();
$pdf->AddPage();
$pdf->SetTextColor(17, 24, 39);

$pdf->SetFont('Helvetica', 'B', 16);
$pdf->Cell(0, 10, 'INVOICE', 0, 1);
$pdf->SetFont('Helvetica', '', 10);
$pdf->SetTextColor(100, 116, 139);
$pdf->Cell(0, 6, 'Invoice #INV-' . str_pad((string) $rental['id'], 6, '0', STR_PAD_LEFT), 0, 1);
$pdf->Cell(0, 6, 'Date: ' . date('d M Y', strtotime($rental['booked_at'])), 0, 1);
$pdf->Ln(6);

// Bill To
$pdf->SetTextColor(17, 24, 39);
$pdf->SetFont('Helvetica', 'B', 11);
$pdf->Cell(0, 7, 'Billed To', 0, 1);
$pdf->SetFont('Helvetica', '', 10);
$pdf->Cell(0, 6, invoiceClean($rental['user_name']), 0, 1);
$pdf->Cell(0, 6, invoiceClean($rental['user_email']), 0, 1);
if (!empty($rental['user_phone'])) {
    $pdf->Cell(0, 6, invoiceClean($rental['user_phone']), 0, 1);
}
$pdf->Ln(6);

// Vehicle / Rental details table
$pdf->SetFillColor(245, 158, 11);
$pdf->SetTextColor(17, 24, 39);
$pdf->SetFont('Helvetica', 'B', 10);
$pdf->Cell(90, 9, 'Description', 1, 0, 'L', true);
$pdf->Cell(45, 9, 'Detail', 1, 0, 'L', true);
$pdf->Cell(45, 9, 'Amount (INR)', 1, 1, 'R', true);

$pdf->SetFont('Helvetica', '', 10);
$pdf->SetTextColor(30, 41, 59);

$vehicleLabel = invoiceClean($rental['brand'] . ' ' . $rental['model'] . ' (' . $rental['reg_number'] . ')');
$durationParts = [];
if ($rental['days'] > 0)    $durationParts[] = $rental['days'] . 'd';
if ($rental['hours'] > 0)   $durationParts[] = $rental['hours'] . 'h';
if ($rental['minutes'] > 0) $durationParts[] = $rental['minutes'] . 'm';
$duration = implode(' ', $durationParts) ?: '0h';

$pdf->Cell(90, 9, $vehicleLabel, 1);
$pdf->Cell(45, 9, $duration . ' @ Rs.' . number_format((float) $rental['rent_per_day'], 0) . '/day', 1);
$pdf->Cell(45, 9, number_format((float) $rental['total_amount'], 2), 1, 1, 'R');

if ((float) $rental['discount_pct'] > 0) {
    $discountAmt = $rental['total_amount'] - $rental['final_amount'];
    $pdf->Cell(90, 9, 'Membership Discount', 1);
    $pdf->Cell(45, 9, $rental['discount_pct'] . '%', 1);
    $pdf->Cell(45, 9, '-' . number_format((float) $discountAmt, 2), 1, 1, 'R');
}

if ((float) $rental['fine_amount'] > 0) {
    $pdf->Cell(90, 9, 'Late Return Fine', 1);
    $pdf->Cell(45, 9, '-', 1);
    $pdf->Cell(45, 9, number_format((float) $rental['fine_amount'], 2), 1, 1, 'R');
}

$grandTotal = (float) $rental['final_amount'] + (float) $rental['fine_amount'];

$pdf->SetFont('Helvetica', 'B', 11);
$pdf->SetFillColor(17, 24, 39);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(135, 10, 'TOTAL', 1, 0, 'R', true);
$pdf->Cell(45, 10, 'Rs. ' . number_format($grandTotal, 2), 1, 1, 'R', true);

$pdf->Ln(8);
$pdf->SetTextColor(30, 41, 59);
$pdf->SetFont('Helvetica', '', 10);
$pdf->Cell(0, 6, 'Payment Method: ' . invoiceClean($rental['payment_method'] === 'UPI' ? 'UPI' : 'Cash on Delivery'), 0, 1);
$pdf->Cell(0, 6, 'Payment Status: ' . invoiceClean(ucfirst(str_replace('_', ' ', $rental['payment_status']))), 0, 1);
if (!empty($rental['pickup_datetime'])) {
    $pdf->Cell(0, 6, 'Pickup: ' . date('d M Y, h:i A', strtotime($rental['pickup_datetime'])), 0, 1);
}
if (!empty($rental['return_datetime'])) {
    $pdf->Cell(0, 6, 'Return: ' . date('d M Y, h:i A', strtotime($rental['return_datetime'])), 0, 1);
}

$pdf->Output('D', 'Invoice-' . $rental['id'] . '.pdf');
exit;
