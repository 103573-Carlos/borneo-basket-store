<?php
// public/test_track1.php
// TEMPORARY Track 1 Test Harness (Delete before final zip submission!)

session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/order_state.php';

$message = '';

if (isset($_GET['action'])) {
    $action = $_GET['action'];

    if ($action === 'seed') {
        // 1. Create or fetch test member
        $email = 'carlos.test@borneobasket.com';
        $stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $userId = $stmt->fetchColumn();

        if (!$userId) {
            $hash = password_hash('Kraf@Sarawak2026', PASSWORD_DEFAULT);
            $insUser = $pdo->prepare("
                INSERT INTO users (full_name, email, phone, address_line, postcode, city, state, password_hash, role)
                VALUES ('Carlos Darrel', ?, '0128765432', 'Lot 12, Jalan Muara Tuang', '94300', 'Kota Samarahan', 'Sarawak', ?, 'member')
            ");
            $insUser->execute([$email, $hash]);
            $userId = (int) $pdo->lastInsertId();
        }

        // 2. Create test category
        $pdo->exec("INSERT IGNORE INTO categories (name, description, is_active) VALUES ('Woven Crafts', 'Traditional handwoven Sarawak baskets and mats', 1)");
        $catId = (int) $pdo->query("SELECT category_id FROM categories WHERE name = 'Woven Crafts'")->fetchColumn();

        // 3. Seed 2 test crafts (one normal stock, one cheap RM10 item to test RM15 minimum rule)
        $pdo->prepare("
            INSERT INTO products (category_id, name, description, price, stock, image_filename, is_available, ethnic_group, cultural_note)
            VALUES (?, 'Bidayuh Tambok Basket', 'Handwoven bamboo carrying basket from Serian.', 85.00, 3, 'tambok-01.webp', 1, 'Bidayuh', 'Used traditionally for harvesting hill padi.')
            ON DUPLICATE KEY UPDATE stock = 3, is_available = 1
        ")->execute([$catId]);
        $prod1 = (int) $pdo->query("SELECT product_id FROM products WHERE name = 'Bidayuh Tambok Basket'")->fetchColumn();

        $pdo->prepare("
            INSERT INTO products (category_id, name, description, price, stock, image_filename, is_available, ethnic_group, cultural_note)
            VALUES (?, 'Iban Woven Bookmark', 'Small woven bemban reed bookmark.', 10.00, 5, 'bookmark-01.webp', 1, 'Iban', 'Motif inspired by pua kumbu patterns.')
            ON DUPLICATE KEY UPDATE stock = 5, is_available = 1
        ")->execute([$catId]);
        $prod2 = (int) $pdo->query("SELECT product_id FROM products WHERE name = 'Iban Woven Bookmark'")->fetchColumn();

        // 4. Create session & cart with 2 Tambok baskets (RM 170 -> qualifies for free delivery!)
        $_SESSION['user_id'] = $userId;
        $pdo->prepare("DELETE FROM carts WHERE user_id = ?")->execute([$userId]);
        $token = bin2hex(random_bytes(16));
        $pdo->prepare("INSERT INTO carts (user_id, session_token) VALUES (?, ?)")->execute([$userId, $token]);
        $cartId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO cart_items (cart_id, product_id, quantity) VALUES (?, ?, 2)")->execute([$cartId, $prod1]);

        $message = "Seeded test member (ID #{$userId}), 2 crafts, and a cart with 2x Bidayuh Tambok Basket (RM 170.00). Logged in!";
    }

    if ($action === 'seed_under_min' && isset($_SESSION['user_id'])) {
        // Put 1x RM10 bookmark in cart to test Business Rule 1 (RM 15 minimum)
        $userId = (int) $_SESSION['user_id'];
        $cartId = (int) $pdo->query("SELECT cart_id FROM carts WHERE user_id = {$userId}")->fetchColumn();
        $prod2 = (int) $pdo->query("SELECT product_id FROM products WHERE name = 'Iban Woven Bookmark'")->fetchColumn();
        if ($cartId && $prod2) {
            $pdo->prepare("DELETE FROM cart_items WHERE cart_id = ?")->execute([$cartId]);
            $pdo->prepare("INSERT INTO cart_items (cart_id, product_id, quantity) VALUES (?, ?, 1)")->execute([$cartId, $prod2]);
            $message = "Cart updated to 1x RM 10.00 bookmark (below RM 15.00 minimum). Open checkout.php to verify rejection!";
        }
    }

    if ($action === 'test_invalid_jump') {
        $lastOrder = $pdo->query("SELECT order_id, status FROM orders ORDER BY order_id DESC LIMIT 1")->fetch();
        if (!$lastOrder) {
            $message = "No orders in database yet. Complete one checkout first.";
        } else {
            try {
                // Attempt illegal jump: confirmed_processing -> pending_payment (or completed -> cancelled)
                transitionOrderStatus($pdo, (int) $lastOrder['order_id'], 'pending_payment');
                $message = "FAIL: Invalid transition was allowed!";
            } catch (DomainException $e) {
                $message = "PASS: State machine blocked invalid jump ({$e->getMessage()}).";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Track 1 Test Harness</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 680px; margin: 2rem auto; padding: 0 1rem; }
        .btn { display: inline-block; background: #3d4f36; color: #fff; padding: 0.6rem 1rem; text-decoration: none; border-radius: 4px; margin: 0.25rem 0.25rem 0.25rem 0; }
        .msg { background: #f4f6f3; border-left: 4px solid #3d4f36; padding: 0.8rem; margin: 1rem 0; }
    </style>
</head>
<body>
    <h2>Track 1 — Checkout & State Machine Tester</h2>
    <p>Current Session User ID: <strong><?= $_SESSION['user_id'] ?? 'Not logged in' ?></strong></p>

    <?php if ($message): ?>
        <div class="msg"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <p>
        <a class="btn" href="?action=seed">1. Seed Test Data & Login</a>
        <a class="btn" href="checkout.php">2. Open Checkout Page</a>
        <a class="btn" href="?action=seed_under_min">3. Load RM10 Cart (Test Min Rule)</a>
        <a class="btn" href="?action=test_invalid_jump">4. Test Invalid State Jump</a>
    </p>
</body>
</html>