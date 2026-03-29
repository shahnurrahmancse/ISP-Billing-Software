<?php

function formatUserNotificationMessage(mysqli $conn, int $userId, string $message): string
{
    static $paymentPeriodCache = [];

    if (!preg_match('/#(\d+)/', $message, $matches)) {
        return $message;
    }

    if (!preg_match('/Your payment request #\d+ has been (accepted|rejected|deleted by admin)\./', $message, $statusMatch)) {
        return $message;
    }

    $paymentId = (int) $matches[1];

    if (!array_key_exists($paymentId, $paymentPeriodCache)) {
        $paymentPeriodCache[$paymentId] = '';

        $stmt = $conn->prepare("SELECT payment_month, payment_year FROM payments WHERE payment_id = ? AND user_id = ? LIMIT 1");
        $stmt->bind_param("ii", $paymentId, $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $payment = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        if ($payment) {
            $month = trim((string) ($payment['payment_month'] ?? ''));
            $year = trim((string) ($payment['payment_year'] ?? ''));
            $paymentPeriodCache[$paymentId] = trim($month . ' ' . $year);
        }
    }

    $period = $paymentPeriodCache[$paymentId];
    if ($period === '') {
        return $message;
    }

    return "Your {$period} bill request (#{$paymentId}) has been {$statusMatch[1]}.";
}
