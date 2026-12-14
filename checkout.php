<?php
// public/checkout.php
// Track 1: Atomic Checkout Handler with Row-Level Locking & 2 Server-Side Business Rules

session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/order_state.php';

// Temporary helper until Track 4 (Auth) merges session login
$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    header('Location: login.php');
    exit;
}

// Generate CSRF token if not present
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$successOrder = null;

// Fetch member default shipping address
$userStmt = $pdo->prepare("SELECT full_name, address_line, postcode, city, state FROM users WHERE user_id = ?");
$userStmt->execute([$userId]);
$member = $userStmt->fetch();

if (!$member) {
    die('Member account not found.');
}

// Fetch active cart items for display
$cartStmt = $pdo->prepare("
    SELECT c.cart_id, ci.product_id, ci.quantity, p.name, p.price, p.stock, p.is_available
    FROM carts c
    JOIN cart_items ci ON c.cart_id = ci.cart_id
    JOIN products p ON ci.product_id = p.product_id
    WHERE c.user_id = ?
");
$cartStmt->execute([$userId]);
$cartItems = $cartStmt->fetchAll();

function calculateBorneoDeliveryFee(string $postcode, float $subtotal): float
{
    if ($subtotal >= 150.00) {
        return 0.00; // Free shipping over RM 150
    }
    $prefix = (int) substr($postcode, 0, 2);
    if ($prefix >= 93 && $prefix <= 98) {
        return 8.00;  // Sarawak local rate
    }
    if ($prefix >= 87 && $prefix <= 91) {
        return 12.00; // Sabah / Labuan rate
    }
    return 18.00;     // Peninsular Malaysia rate
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken  = $_POST['csrf_token'] ?? '';
    $shipAddress  = trim($_POST['ship_address'] ?? '');
    $shipPostcode = trim($_POST['ship_postcode'] ?? '');
    $shipCity     = trim($_POST['ship_city'] ?? '');
    $shipState    = trim($_POST['ship_state'] ?? '');
    $payMethod    = trim($_POST['payment_method'] ?? 'FPX Online Banking');

    if (!hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = 'Invalid session token. Please refresh and try again.';
    }
    if (empty($cartItems)) {
        $errors[] = 'Your cart is empty.';
    }
    if (strlen($shipAddress) < 10 || strlen($shipAddress) > 200) {
        $errors[] = 'Delivery address must be 10–200 characters.';
    }
    if (!preg_match('/^\d{5}$/', $shipPostcode)) {
        $errors[] = 'Postcode must be exactly 5 digits.';
    }
    if ($shipCity === '' || $shipState === '') {
        $errors[] = 'City and State are required.';
    }
    if (!in_array($payMethod, ['FPX Online Banking', 'Credit/Debit Card', 'Sarawak Pay / S Pay Global'], true)) {
        $errors[] = 'Invalid payment method selected.';
    }

    if (empty($errors)) {
        try {
            // START ATOMIC TRANSACTION
            $pdo->beginTransaction();

            $subtotal = 0.00;
            $lockedProducts = [];
            $cartId = (int) $cartItems[0]['cart_id'];

            // Lock each product row in consistent order to prevent deadlocks & overselling
            $productIds = array_column($cartItems, 'product_id');
            sort($productIds);

            $lockStmt = $pdo->prepare("
                SELECT product_id, name, price, stock, is_available
                FROM products
                WHERE product_id = ?
                FOR UPDATE
            ");

            foreach ($productIds as $pid) {
                $lockStmt->execute([$pid]);
                $prod = $lockStmt->fetch();
                if (!$prod) {
                    throw new RuntimeException("Product ID #{$pid} no longer exists.");
                }
                $lockedProducts[$pid] = $prod;
            }

            // Re-validate stock, availability, and Business Rule 2 (max 10 per craft)
            foreach ($cartItems as $item) {
                $pid = (int) $item['product_id'];
                $qty = (int) $item['quantity'];
                $prod = $lockedProducts[$pid];

                if ((int) $prod['is_available'] !== 1) {
                    throw new RuntimeException("Craft '{$prod['name']}' is currently unavailable.");
                }
                if ($qty < 1 || $qty > 10) {
                    throw new RuntimeException("Business Rule: Maximum 10 units allowed per craft ('{$prod['name']}').");
                }
                if ((int) $prod['stock'] < $qty) {
                    throw new RuntimeException("Insufficient stock for '{$prod['name']}' (Available: {$prod['stock']}).");
                }

                $subtotal += round((float) $prod['price'] * $qty, 2);
            }

            // Business Rule 1: Minimum RM 15.00 order subtotal
            if ($subtotal < 15.00) {
                throw new RuntimeException("Business Rule: Minimum order subtotal is RM 15.00.");
            }

            $deliveryFee = calculateBorneoDeliveryFee($shipPostcode, $subtotal);
            $totalAmount = round($subtotal + $deliveryFee, 2);

            // 1. Insert Order in initial 'pending_payment' state
            $orderStmt = $pdo->prepare("
                INSERT INTO orders (user_id, status, subtotal, delivery_fee, total_amount, ship_address, ship_postcode, ship_city, ship_state)
                VALUES (?, 'pending_payment', ?, ?, ?, ?, ?, ?, ?)
            ");
            $orderStmt->execute([
                $userId, $subtotal, $deliveryFee, $totalAmount,
                $shipAddress, $shipPostcode, $shipCity, $shipState
            ]);
            $orderId = (int) $pdo->lastInsertId();

            // 2. Insert Order Item snapshots & deduct locked stock
            $oiStmt = $pdo->prepare("
                INSERT INTO order_items (order_id, product_id, product_name_snap, unit_price_snap, quantity)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stockStmt = $pdo->prepare("
                UPDATE products
                SET stock = stock - ?,
                    is_available = IF(stock - ? <= 0, 0, is_available)
                WHERE product_id = ?
            ");

            foreach ($cartItems as $item) {
                $pid = (int) $item['product_id'];
                $qty = (int) $item['quantity'];
                $prod = $lockedProducts[$pid];

                $oiStmt->execute([$orderId, $pid, $prod['name'], $prod['price'], $qty]);
                $stockStmt->execute([$qty, $qty, $pid]);
            }

            // 3. Record Dummy Payment & advance State Machine (pending_payment -> confirmed_processing)
            $receiptNo = 'BB-' . date('Ymd') . '-' . str_pad((string) $orderId, 5, '0', STR_PAD_LEFT);
            $payStmt = $pdo->prepare("
                INSERT INTO payments (order_id, method, amount, status, receipt_no)
                VALUES (?, ?, ?, 'paid', ?)
            ");
            $payStmt->execute([$orderId, $payMethod, $totalAmount, $receiptNo]);

            transitionOrderStatus($pdo, $orderId, 'confirmed_processing', null);

            // 4. Clear member cart items
            $clearStmt = $pdo->prepare("DELETE FROM cart_items WHERE cart_id = ?");
            $clearStmt->execute([$cartId]);

            // COMMIT ENTIRE TRANSACTION
            $pdo->commit();

            $successOrder = [
                'order_id'     => $orderId,
                'receipt_no'   => $receiptNo,
                'subtotal'     => $subtotal,
                'delivery_fee' => $deliveryFee,
                'total_amount' => $totalAmount,
                'status'       => 'confirmed_processing'
            ];
            $cartItems = [];

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout — Borneo Basket</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 760px; margin: 2rem auto; padding: 0 1rem; color: #1f2933; }
        h1 { color: #3d4f36; }
        .box { border: 1px solid #cbd2c7; border-radius: 6px; padding: 1.25rem; margin-bottom: 1.25rem; }
        .error { background: #fde8e8; border-color: #f8b4b4; color: #9b1c1c; }
        .success { background: #f4f6f3; border-color: #3d4f36; }
        label { display: block; font-weight: 600; margin-top: 0.75rem; }
        input, select { width: 100%; padding: 0.5rem; margin-top: 0.25rem; box-sizing: border-box; }
        button { background: #3d4f36; color: #fff; border: none; padding: 0.75rem 1.5rem; border-radius: 4px; margin-top: 1rem; cursor: pointer; font-size: 1rem; }
        table { width: 100%; border-collapse: collapse; margin-top: 0.5rem; }
        th, td { border-bottom: 1px solid #e4e7eb; padding: 0.5rem; text-align: left; }
    </style>
</head>
<body>
    <h1>Borneo Basket — Checkout</h1>

    <?php if (!empty($errors)): ?>
        <div class="box error">
            <strong>Checkout could not be completed:</strong>
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($successOrder): ?>
        <div class="box success">
            <h2>Order Confirmed!</h2>
            <p><strong>Receipt No:</strong> <?= htmlspecialchars($successOrder['receipt_no'], ENT_QUOTES, 'UTF-8') ?></p>
            <p><strong>Order ID:</strong> #<?= (int) $successOrder['order_id'] ?></p>
            <p><strong>Status:</strong> <?= htmlspecialchars($successOrder['status'], ENT_QUOTES, 'UTF-8') ?></p>
            <p><strong>Subtotal:</strong> RM <?= number_format($successOrder['subtotal'], 2) ?></p>
            <p><strong>Delivery Fee:</strong> RM <?= number_format($successOrder['delivery_fee'], 2) ?></p>
            <p><strong>Total Paid:</strong> RM <?= number_format($successOrder['total_amount'], 2) ?></p>
        </div>
    <?php elseif (empty($cartItems)): ?>
        <div class="box">
            <p>Your cart is currently empty.</p>
        </div>
    <?php else: ?>
        <div class="box">
            <h3>Order Summary</h3>
            <table>
                <thead>
                    <tr>
                        <th>Craft</th>
                        <th>Unit Price</th>
                        <th>Qty</th>
                        <th>Line Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $previewSubtotal = 0.0; ?>
                    <?php foreach ($cartItems as $item): ?>
                        <?php $line = (float) $item['price'] * (int) $item['quantity']; $previewSubtotal += $line; ?>
                        <tr>
                            <td><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td>RM <?= number_format((float) $item['price'], 2) ?></td>
                            <td><?= (int) $item['quantity'] ?></td>
                            <td>RM <?= number_format($line, 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p><strong>Subtotal:</strong> RM <?= number_format($previewSubtotal, 2) ?> <em>(Delivery fee calculated by postcode; free over RM 150.00)</em></p>
        </div>

        <form method="POST" class="box">
            <h3>Shipping & Payment</h3>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="ship_address">Delivery Address</label>
            <input type="text" id="ship_address" name="ship_address" maxlength="200" required
                   value="<?= htmlspecialchars($_POST['ship_address'] ?? $member['address_line'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="ship_postcode">Postcode (5 digits)</label>
            <input type="text" id="ship_postcode" name="ship_postcode" pattern="\d{5}" maxlength="5" required
                   value="<?= htmlspecialchars($_POST['ship_postcode'] ?? $member['postcode'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="ship_city">City</label>
            <input type="text" id="ship_city" name="ship_city" maxlength="80" required
                   value="<?= htmlspecialchars($_POST['ship_city'] ?? $member['city'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="ship_state">State</label>
            <input type="text" id="ship_state" name="ship_state" maxlength="50" required
                   value="<?= htmlspecialchars($_POST['ship_state'] ?? $member['state'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="payment_method">Payment Method (Simulated)</label>
            <select id="payment_method" name="payment_method">
                <option value="FPX Online Banking">FPX Online Banking</option>
                <option value="Credit/Debit Card">Credit/Debit Card</option>
                <option value="Sarawak Pay / S Pay Global">Sarawak Pay / S Pay Global</option>
            </select>

            <button type="submit">Confirm & Pay</button>
        </form>
    <?php endif; ?>
</body>
</html>