<?php
require_once '../config/db.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare(
    "SELECT order_id, status, total_amount, created_at
     FROM orders
     WHERE user_id = :uid
     ORDER BY created_at DESC"
);
$stmt->execute(['uid' => $user_id]);
$orders = $stmt->fetchAll();

require_once '../includes/header.php';
?>

<h1>My Orders</h1>

<?php if (empty($orders)): ?>
    <p>You have no orders yet.</p>
<?php else: ?>
    <table>
        <tr>
            <th>Order #</th>
            <th>Status</th>
            <th>Total</th>
            <th>Date</th>
            <th></th>
        </tr>
        <?php foreach ($orders as $o): ?>
            <tr>
                <td><?= htmlspecialchars($o['order_id']) ?></td>
                <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $o['status']))) ?></td>
                <td>RM <?= htmlspecialchars(number_format($o['total_amount'], 2)) ?></td>
                <td><?= htmlspecialchars($o['created_at']) ?></td>
                <td><a href="order_detail.php?id=<?= (int)$o['order_id'] ?>">View</a></td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>

<?php require_once '../includes/footer.php'; ?>
