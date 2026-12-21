<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/validators.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$errors = [];
$old = [
    'full_name' => '', 'email' => '', 'phone' => '',
    'address_line' => '', 'postcode' => '', 'city' => '', 'state' => 'Sarawak',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? null);

    [$errors, $data] = validate_profile_fields($_POST);
    $old = $data;

    $pwError = validate_password($_POST['password'] ?? '', $_POST['password_confirm'] ?? '');
    if ($pwError !== null) {
        $errors['password'] = $pwError;
    }

    if (empty($errors['email'])) {
        $check = db()->prepare('SELECT user_id FROM users WHERE email = :email LIMIT 1');
        $check->execute([':email' => $data['email']]);
        if ($check->fetch()) {
            $errors['email'] = 'That email is already registered.';
        }
    }

    if (empty($errors)) {
        $hash = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $stmt = db()->prepare(
            'INSERT INTO users
                (full_name, email, phone, address_line, postcode, city, state, password_hash, role)
             VALUES
                (:full_name, :email, :phone, :address_line, :postcode, :city, :state, :password_hash, :role)'
        );
        $stmt->execute([
            ':full_name'     => $data['full_name'],
            ':email'         => $data['email'],
            ':phone'         => $data['phone'],
            ':address_line'  => $data['address_line'],
            ':postcode'      => $data['postcode'],
            ':city'          => $data['city'],
            ':state'         => $data['state'],
            ':password_hash' => $hash,
            ':role'          => 'member',
        ]);

        header('Location: login.php?registered=1');
        exit;
    }
}

$title = 'Register — Borneo Basket';
require_once __DIR__ . '/../includes/header.php';
?>
<section class="auth-card">
    <h1>Create Account</h1>
    <form method="post" action="register.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

        <label>Full Name
            <input type="text" name="full_name" required minlength="3" maxlength="100" value="<?= e($old['full_name']) ?>">
            <?php if (!empty($errors['full_name'])): ?><small class="error"><?= e($errors['full_name']) ?></small><?php endif; ?>
        </label>

        <label>Email
            <input type="email" name="email" required maxlength="100" value="<?= e($old['email']) ?>">
            <?php if (!empty($errors['email'])): ?><small class="error"><?= e($errors['email']) ?></small><?php endif; ?>
        </label>

        <label>Contact Number (Malaysian mobile)
            <input type="tel" name="phone" required placeholder="0128765432" value="<?= e($old['phone']) ?>">
            <?php if (!empty($errors['phone'])): ?><small class="error"><?= e($errors['phone']) ?></small><?php endif; ?>
        </label>

        <label>Delivery Address
            <input type="text" name="address_line" required minlength="10" maxlength="200" value="<?= e($old['address_line']) ?>">
            <?php if (!empty($errors['address_line'])): ?><small class="error"><?= e($errors['address_line']) ?></small><?php endif; ?>
        </label>

        <label>Postcode
            <input type="text" name="postcode" required pattern="\d{5}" maxlength="5" value="<?= e($old['postcode']) ?>">
            <?php if (!empty($errors['postcode'])): ?><small class="error"><?= e($errors['postcode']) ?></small><?php endif; ?>
        </label>

        <label>City
            <input type="text" name="city" required maxlength="100" value="<?= e($old['city']) ?>">
            <?php if (!empty($errors['city'])): ?><small class="error"><?= e($errors['city']) ?></small><?php endif; ?>
        </label>

        <label>State
            <select name="state" required>
                <?php foreach (MALAYSIA_STATES as $st): ?>
                    <option value="<?= e($st) ?>" <?= $old['state'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['state'])): ?><small class="error"><?= e($errors['state']) ?></small><?php endif; ?>
        </label>

        <label>Password (10–64 chars, upper/lower/number/special)
            <input type="password" name="password" required minlength="10" maxlength="64">
            <?php if (!empty($errors['password'])): ?><small class="error"><?= e($errors['password']) ?></small><?php endif; ?>
        </label>

        <label>Confirm Password
            <input type="password" name="password_confirm" required minlength="10" maxlength="64">
        </label>

        <button type="submit">Register</button>
    </form>
    <p>Already have an account? <a href="login.php">Log in</a></p>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>