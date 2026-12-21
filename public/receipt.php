<?php
require_once '../config/db.php';
require_once '../includes/mailer.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$order_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$order_id) {
    http_response_code(404);
    die('Receipt not found.');
}

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare(
    "SELECT p.payment_id, p.receipt_no, p.method, p.amount, p.status, p.paid_at, p.email_sent_at,
            o.order_id
     FROM payments p
     JOIN orders o ON o.order_id = p.order_id
     WHERE p.order_id = :oid AND o.user_id = :uid"
);
$stmt->execute(['oid' => $order_id, 'uid' => $user_id]);
$payment = $stmt->fetch();

// ---- BUSINESS RULE (Track 6) ----
// A receipt is only ever shown for a payment that actually succeeded.
// A missing payment row, or one marked 'failed', must never render a
// receipt — this is enforced here in PHP, not left to the front end.
if (!$payment || $payment['status'] !== 'paid') {
    http_response_code(404);
    die('Receipt not available for this order.');
}

// Send the confirmation email the first time the receipt is viewed
// (demo only — logs to email_log instead of a real SMTP send).
$justSent = false;
if ($payment['email_sent_at'] === null) {
    $justSent = sendOrderConfirmationEmail($pdo, $order_id);
}

require_once '../includes/header.php';
?>

<h1>Receipt #<?= htmlspecialchars($payment['receipt_no']) ?></h1>
<p>Order: #<?= htmlspecialchars($payment['order_id']) ?></p>
<p>Method: <?= htmlspecialchars($payment['method']) ?></p>
<p>Amount Paid: RM <?= htmlspecialchars(number_format($payment['amount'], 2)) ?></p>
<p>Paid At: <?= htmlspecialchars($payment['paid_at']) ?></p>

<?php if ($justSent): ?>
    <p style="color: green;">A confirmation receipt has been emailed to you.</p>
<?php elseif ($payment['email_sent_at'] !== null): ?>
    <p>Confirmation was already emailed on <?= htmlspecialchars($payment['email_sent_at']) ?>.</p>
<?php else: ?>
    <p style="color: red;">We could not send your confirmation email. Please check "Sent Emails" (demo) for details.</p>
<?php endif; ?>

<p><a href="order_detail.php?id=<?= (int)$payment['order_id'] ?>">&larr; Back to Order</a></p>

<?php require_once '../includes/footer.php'; ?>
