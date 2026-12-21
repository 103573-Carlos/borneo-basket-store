<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

const CART_MAX_ITEM_QTY = 10;

function get_or_create_cart_id(PDO $pdo): int
{
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

    if (empty($_SESSION['cart_token'])) {
        $_SESSION['cart_token'] = bin2hex(random_bytes(32)); // 64 hex chars
    }
    $token = $_SESSION['cart_token'];

    // Prefer an existing cart for the logged-in member
    if ($userId !== null) {
        $stmt = $pdo->prepare('SELECT cart_id FROM carts WHERE user_id = :uid LIMIT 1');
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return (int)$row['cart_id'];
        }
    }

    // Otherwise look up by session_token
    $stmt = $pdo->prepare('SELECT cart_id, user_id FROM carts WHERE session_token = :token LIMIT 1');
    $stmt->execute(['token' => $token]);
    $cart = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($cart) {
        if ($userId !== null && $cart['user_id'] === null) {
            $upd = $pdo->prepare('UPDATE carts SET user_id = :uid WHERE cart_id = :cid');
            $upd->execute(['uid' => $userId, 'cid' => $cart['cart_id']]);
        }
        return (int)$cart['cart_id'];
    }

    $ins = $pdo->prepare('INSERT INTO carts (user_id, session_token) VALUES (:uid, :token)');
    $ins->execute(['uid' => $userId, 'token' => $token]);
    return (int)$pdo->lastInsertId();
}

function get_cart_payload(PDO $pdo, int $cartId): array
{
    $sql = '
        SELECT
            ci.cart_item_id,
            ci.product_id,
            ci.quantity,
            p.name,
            p.price,
            p.stock,
            p.is_available,
            p.image_filename,
            p.ethnic_group,
            ROUND(ci.quantity * p.price, 2) AS line_total
        FROM cart_items ci
        INNER JOIN products p ON p.product_id = ci.product_id
        WHERE ci.cart_id = :cid
        ORDER BY ci.cart_item_id DESC
    ';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['cid' => $cartId]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $subtotal = 0.0;
    $totalQty = 0;
    foreach ($items as &$item) {
        $item['product_id'] = (int)$item['product_id'];
        $item['quantity'] = (int)$item['quantity'];
        $item['stock'] = (int)$item['stock'];
        $item['price'] = (float)$item['price'];
        $item['line_total'] = (float)$item['line_total'];
        $subtotal += $item['line_total'];
        $totalQty += $item['quantity'];
    }
    unset($item);

    return [
        'items' => $items,
        'item_count' => $totalQty,
        'subtotal' => round($subtotal, 2),
    ];
}
