<?php
declare(strict_types=1);

session_start();
require __DIR__ . '/actions.php';


function money(mixed $value): string
{
    return 'RM' . number_format((float) $value, 2);
}

function statusLabel(string $value): string
{
    return ucwords(str_replace('_', ' ', $value));
}

function csrfInput(): void
{
    echo '<input type="hidden" name="csrf" value="' . e($_SESSION['track7_csrf']) . '">';
}

function go(string $tab, ?int $edit = null): never
{
    $query = ['tab' => $tab];
    if ($edit !== null) {
        $query['edit'] = $edit;
    }
    header('Location: index.php?' . http_build_query($query), true, 303);
    exit;
}

function allRows(PDO $db, string $sql, array $params = []): array
{
    $query = $db->prepare($sql);
    $query->execute($params);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

try {
    $config = require __DIR__ . '/config.php';
    $db = $config['db'];
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $admin = filter_var($config['admin_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $adminAccount = $admin
        ? row($db, "SELECT full_name FROM users WHERE user_id = ? AND role = 'admin'", [$admin])
        : null;
} catch (Throwable $exception) {
    error_log((string) $exception);
    http_response_code(500);
    exit('Could not start the admin page. Check the database connection configuration.');
}

if ($adminAccount === null) {
    http_response_code(403);
    exit('Administrator access required. Sign in through the store login page first.');
}

header('Cache-Control: no-store');
$_SESSION['track7_csrf'] ??= bin2hex(random_bytes(32));
$tabs = [
    'products' => 'Products',
    'categories' => 'Categories',
    'members' => 'Members',
    'orders' => 'Orders',
    'audit' => 'Audit log',
];
$requestedTab = $_GET['tab'] ?? 'products';
$tab = is_string($requestedTab) && isset($tabs[$requestedTab]) ? $requestedTab : 'products';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = field('csrf');
    if (!hash_equals($_SESSION['track7_csrf'], $token)) {
        http_response_code(403);
        exit('The form expired. Reopen the admin page and try again.');
    }

    $action = field('action');
    $actionTabs = [
        'product_save' => 'products', 'product_delete' => 'products',
        'category_save' => 'categories', 'category_delete' => 'categories',
        'order_status' => 'orders',
    ];
    $destination = $actionTabs[$action] ?? $tab;
    $newImage = null;
    $commitStarted = false;

    try {
        $db->beginTransaction();
        $message = performAction($config, $admin, $action, $newImage);
        $commitStarted = true;
        $db->commit();
        $_SESSION['track7_flash'] = ['ok', $message];
        unset($_SESSION['track7_form']);
        go($destination);
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        if ($newImage !== null && !$commitStarted) {
            @unlink($config['image_directory'] . DIRECTORY_SEPARATOR . $newImage);
        }
        $message = 'The change could not be saved. Check the record and try again.';
        if ($exception instanceof DomainException) {
            $message = $exception->getMessage();
        } elseif ($exception instanceof PDOException && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
            $message = 'That name is already in use. Product names must be unique within their category.';
        } else {
            error_log((string) $exception);
        }
        $_SESSION['track7_flash'] = ['error', $message];
        $edit = null;
        if (in_array($action, ['product_save', 'category_save'], true)) {
            $edit = filter_var(field('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
            $oldInput = array_filter($_POST, 'is_string');
            unset($oldInput['csrf'], $oldInput['action'], $oldInput['id']);
            $_SESSION['track7_form'] = ['tab' => $destination, 'input' => $oldInput];
        }
        go($destination, $edit);
    }
}

$flash = $_SESSION['track7_flash'] ?? null;
$failedForm = $_SESSION['track7_form'] ?? null;
unset($_SESSION['track7_flash'], $_SESSION['track7_form']);

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$record = [];
$categories = [];
$items = [];
$nextStatuses = [];
$keyword = isset($_GET['q']) && is_string($_GET['q']) ? mb_substr(trim($_GET['q']), 0, 100) : '';
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 1000000],
]) ?: 1;
$pageSize = 30;
$offset = ($page - 1) * $pageSize;
$limit = $pageSize + 1;

try {
    switch ($tab) {
        case 'products':
            $categories = allRows($db, 'SELECT category_id, name FROM categories ORDER BY name');
            $items = allRows($db, "SELECT p.*, c.name AS category FROM products p
                JOIN categories c USING (category_id) ORDER BY p.product_id DESC LIMIT $limit OFFSET $offset");
            if ($editId) {
                $record = row($db, 'SELECT * FROM products WHERE product_id = ?', [$editId]);
            }
            break;
        case 'categories':
            $items = allRows($db, "SELECT * FROM categories ORDER BY name LIMIT $limit OFFSET $offset");
            if ($editId) {
                $record = row($db, 'SELECT * FROM categories WHERE category_id = ?', [$editId]);
            }
            break;
        case 'members':
            $items = allRows($db, "SELECT user_id, full_name, email, phone, city, state, created_at
                FROM users WHERE role = 'member' AND
                (LOCATE(?, full_name) > 0 OR LOCATE(?, email) > 0 OR LOCATE(?, phone) > 0)
                ORDER BY full_name, user_id LIMIT $limit OFFSET $offset", [$keyword, $keyword, $keyword]);
            break;
        case 'orders':
            $nextStatuses = transitions($config);
            $items = allRows($db, "SELECT o.order_id, o.status, o.total_amount, o.created_at, u.full_name
                FROM orders o JOIN users u USING (user_id)
                ORDER BY o.order_id DESC LIMIT $limit OFFSET $offset");
            break;
        case 'audit':
            $items = allRows($db, "SELECT a.*, u.full_name FROM audit_log a
                JOIN users u ON u.user_id = a.admin_id
                ORDER BY a.log_id DESC LIMIT $limit OFFSET $offset");
            break;
    }
} catch (Throwable $exception) {
    error_log((string) $exception);
    http_response_code(500);
    exit('Could not load the admin records. Check the database configuration.');
}

$form = $record ?? [];
if ($record === null) {
    http_response_code(404);
    $flash = ['error', 'The selected record no longer exists.'];
}
if (($failedForm['tab'] ?? null) === $tab) {
    $form = array_replace($form, $failedForm['input']);
}
$hasNext = count($items) > $pageSize;
if ($hasNext) {
    array_pop($items);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($tabs[$tab]) ?> | Borneo Basket Admin</title>
    <link rel="stylesheet" href="admin.css">
    <script src="admin.js" defer></script>
</head>
<body>
<header class="topbar">
    <div><strong>Borneo Basket</strong><span>Store admin</span></div>
    <span><?= e($adminAccount['full_name']) ?></span>
</header>
<nav class="tabs" aria-label="Admin sections">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="?tab=<?= e($key) ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach ?>
</nav>
<main>
    <h1><?= e($tabs[$tab]) ?></h1>
    <?php if ($flash !== null): ?>
        <p class="notice <?= e($flash[0]) ?>" role="<?= $flash[0] === 'error' ? 'alert' : 'status' ?>"><?= e($flash[1]) ?></p>
    <?php endif ?>

    <?php if ($tab === 'products'): ?>
        <section class="panel">
            <h2><?= $record ? 'Edit product' : 'Add product' ?></h2>
            <?php if (!$categories): ?>
                <p>Add a <a href="?tab=categories">category</a> before creating products.</p>
            <?php else: ?>
                <form method="post" enctype="multipart/form-data" class="grid">
                    <?php csrfInput() ?>
                    <input type="hidden" name="action" value="product_save">
                    <input type="hidden" name="id" value="<?= e($record['product_id'] ?? '') ?>">
                    <label>Product name<input name="name" minlength="3" maxlength="100" required value="<?= e($form['name'] ?? '') ?>"></label>
                    <label>Category
                        <select name="category_id" required>
                            <option value="">Choose a category</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= e($category['category_id']) ?>" <?= (int) ($form['category_id'] ?? 0) === (int) $category['category_id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <label class="wide">Description<textarea name="description" minlength="20" maxlength="1000" required><?= e($form['description'] ?? '') ?></textarea></label>
                    <label>Price (RM)<input type="number" name="price" min="0.01" max="99999.99" step="0.01" required value="<?= e($form['price'] ?? '') ?>"></label>
                    <label>Stock<input type="number" name="stock" min="0" max="9999" step="1" required value="<?= e($form['stock'] ?? 0) ?>"></label>
                    <label>Ethnic group<input name="ethnic_group" maxlength="50" required value="<?= e($form['ethnic_group'] ?? '') ?>"></label>
                    <label>Product image <small>JPG, PNG or WebP · 2 MB maximum</small>
                        <input type="file" name="image" accept=".jpg,.jpeg,.png,.webp" <?= $record ? '' : 'required' ?> data-product-image>
                        <?php if ($record): ?><small>Current file: <?= e($record['image_filename']) ?></small><?php endif ?>
                    </label>
                    <label class="wide">Cultural note<textarea name="cultural_note" maxlength="4000"><?= e($form['cultural_note'] ?? '') ?></textarea></label>
                    <label class="check wide"><input type="hidden" name="is_available" value="0"><input type="checkbox" name="is_available" value="1" <?= (int) ($form['is_available'] ?? 1) === 1 ? 'checked' : '' ?>> Available in store</label>
                    <div class="wide form-actions">
                        <button><?= $record ? 'Save changes' : 'Add product' ?></button>
                        <?php if ($record): ?><a href="?tab=products">Cancel edit</a><?php endif ?>
                    </div>
                </form>
            <?php endif ?>
        </section>
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Product</th><th scope="col">Category</th><th scope="col">Price</th><th scope="col">Stock</th><th scope="col">Availability</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td class="product-cell"><img src="<?= e($config['image_url'] . rawurlencode($item['image_filename'])) ?>" alt="" width="44" height="44" loading="lazy"><span><?= e($item['name']) ?></span></td>
                        <td><?= e($item['category']) ?></td><td><?= e(money($item['price'])) ?></td>
                        <td><?= e($item['stock']) ?></td><td><?= $item['is_available'] ? 'Available' : 'Hidden' ?></td>
                        <td><div class="form-actions">
                            <a href="?tab=products&amp;edit=<?= e($item['product_id']) ?>">Edit</a>
                            <form method="post" data-confirm="Delete this product? Products with order history will be unpublished.">
                                <?php csrfInput() ?>
                                <input type="hidden" name="action" value="product_delete">
                                <input type="hidden" name="id" value="<?= e($item['product_id']) ?>">
                                <button class="danger">Delete</button>
                            </form>
                        </div></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>

    <?php elseif ($tab === 'categories'): ?>
        <section class="panel">
            <h2><?= $record ? 'Edit category' : 'Add category' ?></h2>
            <form method="post" class="grid">
                <?php csrfInput() ?>
                <input type="hidden" name="action" value="category_save">
                <input type="hidden" name="id" value="<?= e($record['category_id'] ?? '') ?>">
                <label>Category name<input name="name" maxlength="80" required value="<?= e($form['name'] ?? '') ?>"></label>
                <label class="wide">Description<textarea name="description" maxlength="4000"><?= e($form['description'] ?? '') ?></textarea></label>
                <label class="check wide"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" <?= (int) ($form['is_active'] ?? 1) === 1 ? 'checked' : '' ?>> Active</label>
                <div class="wide form-actions">
                    <button><?= $record ? 'Save changes' : 'Add category' ?></button>
                    <?php if ($record): ?><a href="?tab=categories">Cancel edit</a><?php endif ?>
                </div>
            </form>
        </section>
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Name</th><th scope="col">Description</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr><td><?= e($item['name']) ?></td><td><?= e($item['description']) ?></td><td><?= $item['is_active'] ? 'Active' : 'Inactive' ?></td>
                    <td><div class="form-actions">
                        <a href="?tab=categories&amp;edit=<?= e($item['category_id']) ?>">Edit</a>
                        <form method="post" data-confirm="Delete this category?">
                            <?php csrfInput() ?>
                            <input type="hidden" name="action" value="category_delete">
                            <input type="hidden" name="id" value="<?= e($item['category_id']) ?>">
                            <button class="danger">Delete</button>
                        </form>
                    </div></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>

    <?php elseif ($tab === 'members'): ?>
        <form method="get" class="filter">
            <input type="hidden" name="tab" value="members">
            <label>Search members<input type="search" name="q" maxlength="100" placeholder="Name, email or phone" value="<?= e($keyword) ?>"></label>
            <button>Search</button>
            <?php if ($keyword !== ''): ?><a href="?tab=members">Clear</a><?php endif ?>
        </form>
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Phone</th><th scope="col">City</th><th scope="col">State</th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr><td><?= e($item['full_name']) ?></td><td><?= e($item['email']) ?></td><td><?= e($item['phone']) ?></td><td><?= e($item['city']) ?></td><td><?= e($item['state']) ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>

    <?php elseif ($tab === 'orders'): ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Order</th><th scope="col">Member</th><th scope="col">Total</th><th scope="col">Current status</th><th scope="col">Update status</th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <?php $options = $nextStatuses[$item['status']] ?? []; ?>
                    <tr><td>#<?= e($item['order_id']) ?></td><td><?= e($item['full_name']) ?></td><td><?= e(money($item['total_amount'])) ?></td><td><?= e(statusLabel($item['status'])) ?></td><td>
                    <?php if ($options): ?>
                        <form method="post" class="form-actions">
                            <?php csrfInput() ?>
                            <input type="hidden" name="action" value="order_status">
                            <input type="hidden" name="id" value="<?= e($item['order_id']) ?>">
                            <select name="status" required aria-label="New status for order <?= e($item['order_id']) ?>">
                                <option value="">Choose a status</option>
                                <?php foreach ($options as $status): ?>
                                    <option value="<?= e($status) ?>"><?= e(statusLabel($status)) ?></option>
                                <?php endforeach ?>
                            </select>
                            <button>Update</button>
                        </form>
                    <?php else: ?>
                        <span class="muted">No administrator transition</span>
                    <?php endif ?>
                    </td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>

    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Time</th><th scope="col">Administrator</th><th scope="col">Record</th><th scope="col">Action</th><th scope="col">Before</th><th scope="col">After</th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr><td><?= e($item['created_at']) ?></td><td><?= e($item['full_name']) ?></td>
                        <td><?= e(statusLabel($item['entity_type'])) ?> #<?= e($item['entity_id']) ?></td>
                        <td><?= e(statusLabel($item['action'])) ?></td><td><?= e($item['old_value']) ?></td><td><?= e($item['new_value']) ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>

    <?php if (!$items): ?><p class="muted">No records found.</p><?php endif ?>
    <?php if ($page > 1 || $hasNext): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
                <a href="?<?= e(http_build_query(['tab' => $tab, 'q' => $keyword, 'page' => $page - 1])) ?>">Previous</a>
            <?php endif ?>
            <span>Page <?= e($page) ?></span>
            <?php if ($hasNext): ?>
                <a href="?<?= e(http_build_query(['tab' => $tab, 'q' => $keyword, 'page' => $page + 1])) ?>">Next</a>
            <?php endif ?>
        </div>
    <?php endif ?>
</main>
</body>
</html>
