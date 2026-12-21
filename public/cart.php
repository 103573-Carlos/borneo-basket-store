<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/cart_helper.php';

$isLoggedIn = !empty($_SESSION['user_id']);
$csrfToken = $_SESSION['csrf_token'] ?? '';

if (isset($_GET['checkout'])) {
    if (!$isLoggedIn) {
        header('Location: /login.php?redirect=' . urlencode('/checkout.php'));
        exit;
    }
    header('Location: /checkout.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
  <title>Your Cart — Borneo Basket</title>
</head>
<body>
  <main>
    <h1>Shopping Cart (<span id="cart-badge">0</span>)</h1>
    <div id="cart-alert" role="alert" hidden></div>
    <div id="cart-items"></div>
    <div id="cart-summary" hidden>
      <p>Subtotal: <strong>RM <span id="cart-subtotal">0.00</span></strong></p>
      <a id="checkout-btn" href="/cart.php?checkout=1">Proceed to Checkout</a>
    </div>
  </main>
  <script src="/assets/js/cart.js" defer></script>
</body>
</html>
