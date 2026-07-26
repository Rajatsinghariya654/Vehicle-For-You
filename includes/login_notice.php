<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['login_notice']) || !is_array($_SESSION['login_notice'])) {
    return;
}

$notice = $_SESSION['login_notice'];
unset($_SESSION['login_notice']);

$title = $notice['title'] ?? 'Notice';
$message = $notice['message'] ?? '';
$extraCharges = isset($notice['extraCharges']) ? number_format((float) $notice['extraCharges'], 0) : '0';
$items = $notice['items'] ?? [];

$details = [];
foreach ($items as $item) {
    $details[] = ($item['vehicle'] ?? 'Vehicle') . ' - overdue ' . ($item['overdueDays'] ?? '0 mins') . ', extra ₹' . number_format((float) ($item['extraCharge'] ?? 0), 0);
}

$popupText = $title . "\n\n" . $message;
if ($details) {
    $popupText .= "\n\n" . implode("\n", $details);
}
$popupText .= "\n\nEstimated extra charges: ₹" . $extraCharges;
?>
<script>
alert(<?= json_encode($popupText) ?>);
</script>