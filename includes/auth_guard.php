<?php
// Requires bootstrap.php to be loaded first so $_SESSION is active.

function require_login(): void {
    if (empty($_SESSION['user_id'])) {
        $redirect = urlencode($_SERVER['REQUEST_URI'] ?? '/index.php');
        header("Location: /login.php?redirect={$redirect}");
        exit;
    }
}

function require_admin(): void {
    require_login();
    if (($_SESSION['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('403 Forbidden: Administrator access required.');
    }
}

function verify_csrf(?string $token): void {
    if (
        empty($token) ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        http_response_code(403);
        exit('Invalid or missing CSRF token.');
    }
}