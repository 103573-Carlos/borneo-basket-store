<?php
declare(strict_types=1);

// Adapt this file to the team's existing PDO connection and login session.
$connectionPath = dirname(__DIR__) . '/config/db.php';
if (!is_readable($connectionPath)) {
    throw new RuntimeException('Set the connection path in track7/config.php.');
}
require $connectionPath;

return [
    'db' => db(),
    'admin_id' => $_SESSION['user_id'] ?? null,
    // 'legacy' uses confirmed_processing from the supplied schema.sql.
    // Switch to 'separate' after the team migrates orders and updates checkout.
    'order_flow' => 'legacy',
    // Optional shared Track 1 handler: function (PDO $db, array $order, string $next): void.
    // It runs inside the same transaction as the admin update and audit insert.
    'order_effects' => null,
    // Add the two lecturer-assigned callbacks here once their requirements are supplied.
    // Each callback receives PDO $db, string $action and array $values.
    // Throw DomainException with a user-facing message to reject an operation.
    'lecturer_rules' => [],
    'image_directory' => dirname(__DIR__) . '/uploads/products',
    'image_url' => '../uploads/products/',
];
