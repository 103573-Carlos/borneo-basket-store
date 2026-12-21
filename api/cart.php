<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/cart_helper.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$cartId = get_or_create_cart_id($pdo);

if ($method === 'GET') {
    echo json_encode([
        'ok' => true,
        'cart' => get_cart_payload($pdo, $cartId),
    ]);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

// Optional CSRF check if Track 4 populates $_SESSION['csrf_token']
$csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!empty($_SESSION['csrf_token']) && !hash_equals($_SESSION['csrf_token'], $csrfHeader)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token.']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '', true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON request body.']);
    exit;
}

$action = (string)($payload['action'] ?? '');
$productId = filter_var($payload['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($productId === false) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid product ID.']);
    exit;
}

// Verify product exists & is available
$pStmt = $pdo->prepare('SELECT product_id, name, price, stock, is_available FROM products WHERE product_id = :pid LIMIT 1');
$pStmt->execute(['pid' => $productId]);
$product = $pStmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Product not found.']);
    exit;
}

if ($action === 'remove') {
    $del = $pdo->prepare('DELETE FROM cart_items WHERE cart_id = :cid AND product_id = :pid');
    $del->execute(['cid' => $cartId, 'pid' => $productId]);

    echo json_encode([
        'ok' => true,
        'message' => 'Item removed from cart.',
        'cart' => get_cart_payload($pdo, $cartId),
    ]);
    exit;
}

if (!in_array($action, ['add', 'update'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unsupported cart action.']);
    exit;
}

// Strict integer quantity validation (rejects floats, strings, <= 0)
$rawQty = $payload['quantity'] ?? null;
if (is_bool($rawQty) || filter_var($rawQty, FILTER_VALIDATE_INT) === false) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Quantity must be a whole number.']);
    exit;
}
$qty = (int)$rawQty;

if ($qty < 1) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Quantity must be at least 1.']);
    exit;
}

// Business Rule 2: Per-item ceiling
if ($qty > CART_MAX_ITEM_QTY) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => 'Maximum ' . CART_MAX_ITEM_QTY . ' units allowed per craft item.',
    ]);
    exit;
}

// Business Rule 1: Availability & stock cap
if ((int)$product['is_available'] !== 1 || (int)$product['stock'] <= 0) {
    http_response_code(409);
    echo json_encode(['ok' => false, 'error' => 'This craft is currently unavailable or out of stock.']);
    exit;
}

$existingStmt = $pdo->prepare('SELECT quantity FROM cart_items WHERE cart_id = :cid AND product_id = :pid LIMIT 1');
$existingStmt->execute(['cid' => $cartId, 'pid' => $productId]);
$existingQty = (int)($existingStmt->fetchColumn() ?: 0);

$targetQty = ($action === 'add') ? ($existingQty + $qty) : $qty;

if ($targetQty > CART_MAX_ITEM_QTY) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'error' => 'Cart limit is ' . CART_MAX_ITEM_QTY . ' units for this item.',
    ]);
    exit;
}

if ($targetQty > (int)$product['stock']) {
    http_response_code(409);
    echo json_encode([
        'ok' => false,
        'error' => 'Only ' . (int)$product['stock'] . ' in stock.',
    ]);
    exit;
}

$upsert = $pdo->prepare('
    INSERT INTO cart_items (cart_id, product_id, quantity)
    VALUES (:cid, :pid, :qty)
    ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)
');
$upsert->execute([
    'cid' => $cartId,
    'pid' => $productId,
    'qty' => $targetQty,
]);

// Touch carts.updated_at
$pdo->prepare('UPDATE carts SET updated_at = CURRENT_TIMESTAMP WHERE cart_id = :cid')
    ->execute(['cid' => $cartId]);

echo json_encode([
    'ok' => true,
    'message' => $action === 'add' ? 'Added to cart.' : 'Quantity updated.',
    'cart' => get_cart_payload($pdo, $cartId),
]);
