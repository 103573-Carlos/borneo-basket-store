<?php
/**
 * Track 6 — Demo mailer.
 *
 * This does NOT send a real email (no SMTP credentials wired up for the
 * demo). Instead it builds a realistic receipt email and writes it to the
 * email_log table, so the page/demo can show "Sent Emails" as evidence,
 * and the failure test can simulate a failed send by forcing $forceFail.
 *
 * Call this once, right after a payment is confirmed as 'paid'.
 */

function sendOrderConfirmationEmail(PDO $pdo, int $order_id, bool $forceFail = false): bool
{
    $stmt = $pdo->prepare(
        "SELECT o.order_id, o.total_amount, o.created_at,
                u.email, u.full_name
         FROM orders o
         JOIN users u ON u.user_id = o.user_id
         WHERE o.order_id = :oid"
    );
    $stmt->execute(['oid' => $order_id]);
    $row = $stmt->fetch();

    if (!$row) {
        return false;
    }

    $to = $row['email'];
    $subject = "Borneo Basket - Order #{$row['order_id']} Receipt";

    $body = "Dear {$row['full_name']},\n\n"
        . "Thank you for your purchase from Borneo Basket.\n\n"
        . "Order Number: #{$row['order_id']}\n"
        . "Order Date: {$row['created_at']}\n"
        . "Total Paid: RM " . number_format($row['total_amount'], 2) . "\n\n"
        . "You can view your full receipt and order history anytime by "
        . "logging into your account.\n\n"
        . "Terima kasih,\nBorneo Basket Sdn. Bhd.";

    // Simulate success/failure. $forceFail lets the failure-handling test
    // deliberately exercise the "mail failed" path without needing a real
    // broken mail server.
    $didSend = !$forceFail;
    $status  = $didSend ? 'sent' : 'failed';

    $logStmt = $pdo->prepare(
        "INSERT INTO email_log (order_id, to_email, subject, body, status)
         VALUES (:oid, :to_email, :subject, :body, :status)"
    );
    $logStmt->execute([
        'oid'      => $order_id,
        'to_email' => $to,
        'subject'  => $subject,
        'body'     => $body,
        'status'   => $status,
    ]);

    // Record on the payments row that we attempted (and succeeded) a send,
    // so a receipt page can show "confirmation emailed" without re-sending.
    if ($didSend) {
        $pdo->prepare(
            "UPDATE payments SET email_sent_at = NOW()
             WHERE order_id = :oid AND email_sent_at IS NULL"
        )->execute(['oid' => $order_id]);
    }

    return $didSend;
}
