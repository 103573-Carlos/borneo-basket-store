<?php
require_once '../config/db.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Members only see emails tied to their own orders.
// (Demo "outbox" page — stands in for a real mail inbox for testing/evidence.)
$stmt = $pdo->prepare(
    "SELECT e.order_id, e.to_email, e.subject, e.body, e.status, e.sent_at
     FROM email_log e
     JOIN orders o ON o.order_id = e.order_id
     WHERE o.user_id = :uid
     ORDER BY e.sent_at DESC"
);
$stmt->execute(['uid' => $user_id]);
$emails = $stmt->fetchAll();

require_once '../includes/header.php';
?>

<h1>Sent Emails (Demo)</h1>
<p><em>This is a demo outbox simulating real email delivery, since no live SMTP
server is configured. Each row below is a real database record showing what
would have been sent.</em></p>

<?php if (empty($emails)): ?>
    <p>No emails sent yet.</p>
<?php else: ?>
    <?php foreach ($emails as $e): ?>
        <div style="border:1px solid #ccc; padding:10px; margin-bottom:10px;">
            <p><strong>To:</strong> <?= htmlspecialchars($e['to_email']) ?></p>
            <p><strong>Subject:</strong> <?= htmlspecialchars($e['subject']) ?></p>
            <p><strong>Status:</strong>
                <span style="color: <?= $e['status'] === 'sent' ? 'green' : 'red' ?>;">
                    <?= htmlspecialchars(ucfirst($e['status'])) ?>
                </span>
            </p>
            <p><strong>Sent At:</strong> <?= htmlspecialchars($e['sent_at']) ?></p>
            <pre style="white-space: pre-wrap;"><?= htmlspecialchars($e['body']) ?></pre>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once '../includes/footer.php'; ?>
