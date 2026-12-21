<?php
require_once '../config/db.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$order_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$order_id) {
    http_response_code(404);
    die('Order not found.');
}

$user_id = $_SESSION['user_id'];

// Ownership check: a member can only view their own order
$stmt = $pdo->prepare("SELECT * FROM orders WHERE order_id = :oid AND user_id = :uid");
$stmt->execute(['oid' => $order_id, 'uid' => $user_id]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    die('Order not found.');
}

// Always read the SNAPSHOT columns, never live-join back to products —
// the product's current name/price may differ from what was actually bought.
$itemStmt = $pdo->prepare(
    "SELECT product_name_snap, unit_price_snap, quantity
     FROM order_items
     WHERE order_id = :oid"
);
$itemStmt->execute(['oid' => $order_id]);
$items = $itemStmt->fetchAll();

require_once '../includes/header.php';
?>

<h1>Order #<?= htmlspecialchars($order['order_id']) ?></h1>
<p>Status: <?= htmlspecialchars(ucwords(str_replace('_', ' ', $order['status']))) ?></p>

<table>
    <tr>
        <th>Product</th>
        <th>Unit Price</th>
        <th>Qty</th>
        <th>Subtotal</th>
    </tr>
    <?php foreach ($items as $it): ?>
        <tr>
            <td><?= htmlspecialchars($it['product_name_snap']) ?></td>
            <td>RM <?= htmlspecialchars(number_format($it['unit_price_snap'], 2)) ?></td>
            <td><?= htmlspecialchars($it['quantity']) ?></td>
            <td>RM <?= htmlspecialchars(number_format($it['unit_price_snap'] * $it['quantity'], 2)) ?></td>
        </tr>
    <?php endforeach; ?>
</table>

<p>Subtotal: RM <?= htmlspecialchars(number_format($order['subtotal'], 2)) ?></p>
<p>Delivery Fee: RM <?= htmlspecialchars(number_format($order['delivery_fee'], 2)) ?></p>
<p><strong>Total: RM <?= htmlspecialchars(number_format($order['total_amount'], 2)) ?></strong></p>

<?php if (in_array($order['status'], ['completed', 'confirmed_processing'], true)): ?>
    <a href="receipt.php?id=<?= (int)$order['order_id'] ?>">View Receipt</a>
<?php endif; ?>

<p><a href="orders.php">&larr; Back to My Orders</a></p>

<?php require_once '../includes/footer.php'; ?>
