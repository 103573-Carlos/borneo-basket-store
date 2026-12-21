<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/validators.php';

require_login();

$userId = (int) $_SESSION['user_id'];
$errors = [];
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? null);

    [$errors, $data] = validate_profile_fields($_POST);

    if (empty($errors['email'])) {
        $check = db()->prepare(
            'SELECT user_id FROM users WHERE email = :email AND user_id <> :id LIMIT 1'
        );
        $check->execute([':email' => $data['email'], ':id' => $userId]);
        if ($check->fetch()) {
            $errors['email'] = 'That email is already used by another account.';
        }
    }

    if (empty($errors)) {
        // Strictly bound to session user_id (prevents IDOR)
        $stmt = db()->prepare(
            'UPDATE users
             SET full_name = :full_name,
                 email = :email,
                 phone = :phone,
                 address_line = :address_line,
                 postcode = :postcode,
                 city = :city,
                 state = :state
             WHERE user_id = :id'
        );
        $stmt->execute([
            ':full_name'    => $data['full_name'],
            ':email'        => $data['email'],
            ':phone'        => $data['phone'],
            ':address_line' => $data['address_line'],
            ':postcode'     => $data['postcode'],
            ':city'         => $data['city'],
            ':state'        => $data['state'],
            ':id'           => $userId,
        ]);

        $_SESSION['full_name'] = $data['full_name'];
        $notice = 'Profile updated.';
    }
}

$stmt = db()->prepare(
    'SELECT full_name, email, phone, address_line, postcode, city, state, role
     FROM users
     WHERE user_id = :id
     LIMIT 1'
);
$stmt->execute([':id' => $userId]);
$user = $stmt->fetch();

if (!$user) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

$title = 'My Profile — Borneo Basket';
require_once __DIR__ . '/../includes/header.php';
?>
<section class="auth-card">
    <h1>My Profile</h1>
    <?php if ($notice !== ''): ?><p class="notice"><?= e($notice) ?></p><?php endif; ?>

    <form method="post" action="profile.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

        <label>Full Name
            <input type="text" name="full_name" required minlength="3" maxlength="100" value="<?= e($user['full_name']) ?>">
            <?php if (!empty($errors['full_name'])): ?><small class="error"><?= e($errors['full_name']) ?></small><?php endif; ?>
        </label>

        <label>Email
            <input type="email" name="email" required maxlength="100" value="<?= e($user['email']) ?>">
            <?php if (!empty($errors['email'])): ?><small class="error"><?= e($errors['email']) ?></small><?php endif; ?>
        </label>

        <label>Contact Number
            <input type="tel" name="phone" required value="<?= e($user['phone']) ?>">
            <?php if (!empty($errors['phone'])): ?><small class="error"><?= e($errors['phone']) ?></small><?php endif; ?>
        </label>

        <label>Delivery Address
            <input type="text" name="address_line" required minlength="10" maxlength="200" value="<?= e($user['address_line']) ?>">
            <?php if (!empty($errors['address_line'])): ?><small class="error"><?= e($errors['address_line']) ?></small><?php endif; ?>
        </label>

        <label>Postcode
            <input type="text" name="postcode" required pattern="\d{5}" maxlength="5" value="<?= e($user['postcode']) ?>">
            <?php if (!empty($errors['postcode'])): ?><small class="error"><?= e($errors['postcode']) ?></small><?php endif; ?>
        </label>

        <label>City
            <input type="text" name="city" required maxlength="100" value="<?= e($user['city']) ?>">
            <?php if (!empty($errors['city'])): ?><small class="error"><?= e($errors['city']) ?></small><?php endif; ?>
        </label>

        <label>State
            <select name="state" required>
                <?php foreach (MALAYSIA_STATES as $st): ?>
                    <option value="<?= e($st) ?>" <?= $user['state'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['state'])): ?><small class="error"><?= e($errors['state']) ?></small><?php endif; ?>
        </label>

        <button type="submit">Save Changes</button>
    </form>

    <form method="post" action="logout.php" style="margin-top: 1rem;">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <button type="submit">Log Out</button>
    </form>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?> 