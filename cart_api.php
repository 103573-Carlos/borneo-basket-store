<?php
// public/cart_api.php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/config.php';

function sendJson(int $statusCode, array $payload): void {
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(405, ['ok' => false, 'error_code' => 'METHOD_NOT_ALLOWED', 'message' => 'POST required.']);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    sendJson(400, ['ok' => false, 'error_code' => 'INVALID_JSON', 'message' => 'Malformed JSON payload.']);
}

// CSRF Check
$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($data['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
    sendJson(403, ['ok' => false, 'error_code' => 'INVALID_CSRF', 'message' => 'Invalid CSRF token.']);
}

$action    = $data['action'] ?? '';
$productId = filter_var($data['product_id'] ?? null, FILTER_VALIDATE_INT);
$quantity  = filter_var($data['quantity'] ?? null, FILTER_VALIDATE_INT);

// Example: Require login or handle guest session
$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    // If Option A: handle $_SESSION['guest_cart'] here, or return 401 if login is required first
    sendJson(401, ['ok' => false, 'error_code' => 'AUTH_REQUIRED', 'message' => 'Please log in to manage your cart.', 'redirect' => 'login.php']);
}

try {
    // Ensure user has a cart row
    $stmt = $pdo->prepare("SELECT cart_id FROM carts WHERE user_id = ?");
    $stmt->execute([$userId]);
    $cartId = $stmt->fetchColumn();

    if (!$cartId) {
        $token = bin2hex(random_bytes(16));
        $ins = $pdo->prepare("INSERT INTO carts (user_id, session_token) VALUES (?, ?)");
        $ins->execute([$userId, $token]);
        $cartId = (int) $pdo->lastInsertId();
    }

    if ($action === 'add' || $action === 'update') {
        if (!$productId || $productId < 1 || $quantity === false || $quantity < 1) {
            sendJson(422, ['ok' => false, 'error_code' => 'INVALID_INPUT', 'message' => 'Quantity must be a positive integer.']);
        }

        // Fetch product & check availability + stock
        $pStmt = $pdo->prepare("SELECT product_id, name, price, stock, is_available FROM products WHERE product_id = ?");
        $pStmt->execute([$productId]);
        $product = $pStmt->fetch();

        if (!$product || (int)$product['is_available'] !== 1) {
            sendJson(422, ['ok' => false, 'error_code' => 'UNAVAILABLE', 'message' => 'This craft is currently unavailable.']);
        }

        // Check existing quantity if action === 'add'
        $curStmt = $pdo->prepare("SELECT quantity FROM cart_items WHERE cart_id = ? AND product_id = ?");
        $curStmt->execute([$cartId, $productId]);
        $existingQty = (int) ($curStmt->fetchColumn() ?: 0);

        $targetQty = ($action === 'add') ? ($existingQty + $quantity) : $quantity;

        // Business Rule 1: Cannot exceed available stock
        if ($targetQty > (int)$product['stock']) {
            sendJson(422, [
                'ok' => false,
                'error_code' => 'EXCEEDS_STOCK',
                'message' => "Only {$product['stock']} unit(s) of '{$product['name']}' available."
            ]);
        }

        // Business Rule 2: Max 8 distinct craft types per cart (when adding a new product)
        if ($existingQty === 0) {
            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM cart_items WHERE cart_id = ?");
            $countStmt->execute([$cartId]);
            if ((int)$countStmt->fetchColumn() >= 8) {
                sendJson(422, [
                    'ok' => false,
                    'error_code' => 'MAX_DISTINCT_ITEMS',
                    'message' => 'Business Rule: Maximum 8 distinct craft types allowed per order.'
                ]);
            }
        }

        if ($existingQty > 0) {
            $upd = $pdo->prepare("UPDATE cart_items SET quantity = ? WHERE cart_id = ? AND product_id = ?");
            $upd->execute([$targetQty, $cartId, $productId]);
        } else {
            $insItem = $pdo->prepare("INSERT INTO cart_items (cart_id, product_id, quantity) VALUES (?, ?, ?)");
            $insItem->execute([$cartId, $productId, $targetQty]);
        }
    } elseif ($action === 'remove') {
        if (!$productId || $productId < 1) {
            sendJson(422, ['ok' => false, 'error_code' => 'INVALID_INPUT', 'message' => 'Invalid product ID.']);
        }
        $del = $pdo->prepare("DELETE FROM cart_items WHERE cart_id = ? AND product_id = ?");
        $del->execute([$cartId, $productId]);
    } elseif ($action !== 'fetch') {
        sendJson(400, ['ok' => false, 'error_code' => 'UNKNOWN_ACTION', 'message' => 'Invalid cart action.']);
    }

    // Re-query authoritative cart state to return to DOM
    $itemsStmt = $pdo->prepare("
        SELECT ci.product_id, ci.quantity, p.name, p.price, p.stock, p.image_filename
        FROM cart_items ci
        JOIN products p ON ci.product_id = p.product_id
        WHERE ci.cart_id = ?
    ");
    $itemsStmt->execute([$cartId]);
    $rows = $itemsStmt->fetchAll();

    $items = [];
    $subtotal = 0.0;
    $itemCount = 0;

    foreach ($rows as $r) {
        $lineTotal = round((float)$r['price'] * (int)$r['quantity'], 2);
        $subtotal += $lineTotal;
        $itemCount += (int)$r['quantity'];
        $items[] = [
            'product_id'     => (int)$r['product_id'],
            'name'           => $r['name'],
            'price'          => (float)$r['price'],
            'quantity'       => (int)$r['quantity'],
            'stock'          => (int)$r['stock'],
            'line_total'     => $lineTotal,
            'image_filename' => $r['image_filename']
        ];
    }

    sendJson(200, [
        'ok' => true,
        'message' => 'Cart updated.',
        'cart' => [
            'item_count' => $itemCount,
            'subtotal' => round($subtotal, 2),
            'qualifies_free_shipping' => ($subtotal >= 150.00),
            'items' => $items
        ]
    ]);

} catch (Throwable $e) {
    // Do not leak raw SQL errors to client (matches Track 4 error-hiding rule)
    sendJson(500, ['ok' => false, 'error_code' => 'SERVER_ERROR', 'message' => 'Unable to update cart right now.']);
}