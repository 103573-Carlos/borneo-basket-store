<?php
// public/order_state.php
// Track 1: Strict Order State-Machine Helper

const ORDER_TRANSITIONS = [
    'pending_payment'      => ['confirmed_processing', 'cancelled', 'failed'],
    'confirmed_processing' => ['completed', 'cancelled'],
    'completed'            => [],
    'cancelled'            => [],
    'failed'               => [],
];

function isValidOrderTransition(string $currentStatus, string $nextStatus): bool
{
    if (!isset(ORDER_TRANSITIONS[$currentStatus])) {
        return false;
    }
    return in_array($nextStatus, ORDER_TRANSITIONS[$currentStatus], true);
}

function transitionOrderStatus(PDO $pdo, int $orderId, string $nextStatus, ?int $adminId = null): void
{
    $stmt = $pdo->prepare("SELECT status FROM orders WHERE order_id = ? FOR UPDATE");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();

    if (!$order) {
        throw new RuntimeException("Order #{$orderId} not found.");
    }

    $currentStatus = $order['status'];

    if (!isValidOrderTransition($currentStatus, $nextStatus)) {
        throw new DomainException("Invalid order status jump: {$currentStatus} -> {$nextStatus}");
    }

    $update = $pdo->prepare("UPDATE orders SET status = ? WHERE order_id = ?");
    $update->execute([$nextStatus, $orderId]);

    if ($adminId !== null) {
        $log = $pdo->prepare(
            "INSERT INTO audit_log (admin_id, entity_type, entity_id, action, old_value, new_value)
             VALUES (?, 'order', ?, 'status_change', ?, ?)"
        );
        $log->execute([$adminId, $orderId, $currentStatus, $nextStatus]);
    }
}