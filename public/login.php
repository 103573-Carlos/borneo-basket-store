<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth_guard.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$email = '';
$rawRedirect = $_GET['redirect'] ?? $_POST['redirect'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? null);

    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare(
        'SELECT user_id, full_name, password_hash, role
         FROM users
         WHERE email = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id']   = (int) $user['user_id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role']      = $user['role'];

        // Only allow local relative redirects (prevents open redirect attacks)
        if (is_string($rawRedirect) && preg_match('#^/[A-Za-z0-9_\-/\.\?=&]+$#', $rawRedirect)) {
            header('Location: ' . $rawRedirect);
        } else {
            header('Location: index.php');
        }
        exit;
    }

    $error = 'Invalid email or password.';
}

$title = 'Login — Borneo Basket';
require_once __DIR__ . '/../includes/header.php';
?>
<section class="auth-card">
    <h1>Log In</h1>
    <?php if (isset($_GET['registered'])): ?>
        <p class="notice">Account created. Please log in.</p>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <p class="error"><?= e($error) ?></p>
    <?php endif; ?>

    <form method="post" action="login.php">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="redirect" value="<?= e($rawRedirect) ?>">

        <label>Email
            <input type="email" name="email" required value="<?= e($email) ?>">
        </label>

        <label>Password
            <input type="password" name="password" required>
        </label>

        <button type="submit">Log In</button>
    </form>
    <p>New here? <a href="register.php">Create an account</a></p>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?> 