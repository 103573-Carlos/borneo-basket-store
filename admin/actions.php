<?php
declare(strict_types=1);

function field(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function recordId(string $key): int
{
    $id = filter_var(field($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new DomainException('Select a valid record.');
    }
    return $id;
}

function formText(string $key, string $label, int $min, int $max): string
{
    $value = field($key);
    $length = mb_strlen($value, 'UTF-8');
    if ($length < $min || $length > $max) {
        throw new DomainException("$label must contain $min to $max characters.");
    }
    return $value;
}

function row(PDO $db, string $sql, array $params): ?array
{
    $query = $db->prepare($sql);
    $query->execute($params);
    return $query->fetch(PDO::FETCH_ASSOC) ?: null;
}

function execute(PDO $db, string $sql, array $params): void
{
    $query = $db->prepare($sql);
    $query->execute($params);
}

function lockedRecord(PDO $db, string $table, int $id): array
{
    $key = [
        'products' => 'product_id',
        'categories' => 'category_id',
        'orders' => 'order_id',
    ][$table];
    $record = row($db, "SELECT * FROM $table WHERE $key = ? FOR UPDATE", [$id]);
    if ($record === null) {
        throw new DomainException('This record no longer exists.');
    }
    return $record;
}

function audit(PDO $db, int $admin, string $kind, int $id, string $action, string $old, string $new): void
{
    if ($old !== $new) {
        execute($db, 'INSERT INTO audit_log
            (admin_id, entity_type, entity_id, action, old_value, new_value)
            VALUES (?, ?, ?, ?, ?, ?)', [$admin, $kind, $id, $action, $old, $new]);
    }
}

function uploadImage(string $directory, bool $required): ?string
{
    $file = $_FILES['image'] ?? ['error' => UPLOAD_ERR_NO_FILE];
    if ($file['error'] === UPLOAD_ERR_NO_FILE && !$required) {
        return null;
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        throw new DomainException('Choose a product image.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_string($file['tmp_name'])
        || !is_uploaded_file($file['tmp_name'])) {
        throw new DomainException('The image could not be uploaded. Choose a file up to 2 MB.');
    }

    $size = filesize($file['tmp_name']);
    if ($size === false || $size < 1 || $size > 2 * 1024 * 1024) {
        throw new DomainException('The image must be up to 2 MB.');
    }

    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $details = @getimagesize($file['tmp_name']);
    if (!isset($extensions[$mime]) || $details === false || $details['mime'] !== $mime) {
        throw new DomainException('Choose a valid JPG, PNG or WebP image.');
    }

    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the product image folder.');
    }
    $filename = bin2hex(random_bytes(20)) . '.' . $extensions[$mime];
    if (!@move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('Could not save the product image.');
    }
    return $filename;
}

function productValues(): array
{
    $price = field('price');
    if (!preg_match('/\A[0-9]{1,5}(?:\.[0-9]{1,2})?\z/', $price) || (float) $price <= 0) {
        throw new DomainException('Price must be RM0.01 to RM99,999.99 with up to two decimal places.');
    }

    $stock = field('stock');
    if (!preg_match('/\A[0-9]{1,4}\z/', $stock)) {
        throw new DomainException('Stock must be a whole number from 0 to 9,999.');
    }
    return [
        'category_id' => recordId('category_id'),
        'name' => formText('name', 'Product name', 3, 100),
        'description' => formText('description', 'Description', 20, 1000),
        'price' => number_format((float) $price, 2, '.', ''),
        'stock' => (int) $stock,
        'is_available' => (int) (field('is_available') === '1'),
        'ethnic_group' => formText('ethnic_group', 'Ethnic group', 1, 50),
        'cultural_note' => formText('cultural_note', 'Cultural note', 0, 4000),
    ];
}

function transitions(array $config): array
{
    $hasEffects = is_callable($config['order_effects']);
    $flow = match ($config['order_flow']) {
        'legacy' => ['confirmed_processing' => ['completed']],
        'separate' => ['confirmed' => ['processing'], 'processing' => ['completed']],
        default => throw new LogicException('Unsupported order_flow in config.php'),
    };
    // Checkout owns payment confirmation. Only enable cancellation when the shared service handles stock/payment effects.
    if ($hasEffects) {
        $flow['pending_payment'] = ['cancelled'];
        foreach ($flow as $status => $next) {
            if ($status !== 'pending_payment') {
                $flow[$status][] = 'cancelled';
            }
        }
    }
    return $flow;
}

function rules(array $config, string $action, array $values): void
{
    foreach ($config['lecturer_rules'] as $rule) {
        $rule($config['db'], $action, $values);
    }
}

function performAction(array $config, int $admin, string $action, ?string &$newImage): string
{
    $db = $config['db'];

    switch ($action) {
        case 'product_save':
            $id = field('id') === '' ? null : recordId('id');
            $values = productValues();
            lockedRecord($db, 'categories', $values['category_id']);
            $old = $id === null ? null : lockedRecord($db, 'products', $id);
            $newImage = uploadImage($config['image_directory'], $old === null);
            $values['image_filename'] = $newImage ?? $old['image_filename'];
            rules($config, $action, ['old' => $old, 'new' => $values]);

            if ($old === null) {
                execute($db, 'INSERT INTO products
                    (category_id, name, description, price, stock, is_available,
                     ethnic_group, cultural_note, image_filename)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', array_values($values));
                return 'Product added.';
            }

            execute($db, 'UPDATE products SET category_id = ?, name = ?, description = ?,
                price = ?, stock = ?, is_available = ?, ethnic_group = ?, cultural_note = ?,
                image_filename = ? WHERE product_id = ?', [...array_values($values), $id]);
            audit($db, $admin, 'product', $id, 'price_change', (string) $old['price'], $values['price']);
            audit($db, $admin, 'product', $id, 'stock_change', (string) $old['stock'], (string) $values['stock']);
            return 'Product saved.';

        case 'product_delete':
            $id = recordId('id');
            $old = lockedRecord($db, 'products', $id);
            rules($config, $action, ['old' => $old]);
            if (row($db, 'SELECT order_item_id FROM order_items WHERE product_id = ? LIMIT 1', [$id])) {
                execute($db, 'UPDATE products SET is_available = 0 WHERE product_id = ?', [$id]);
                return 'Product unpublished. Its previous orders are still available.';
            }
            execute($db, 'DELETE FROM products WHERE product_id = ?', [$id]);
            return 'Product deleted.';

        case 'category_save':
            $id = field('id') === '' ? null : recordId('id');
            $old = $id === null ? null : lockedRecord($db, 'categories', $id);
            $values = [
                'name' => formText('name', 'Category name', 1, 80),
                'description' => formText('description', 'Description', 0, 4000),
                'is_active' => (int) (field('is_active') === '1'),
            ];
            rules($config, $action, ['old' => $old, 'new' => $values]);
            if ($id === null) {
                execute($db, 'INSERT INTO categories (name, description, is_active) VALUES (?, ?, ?)',
                    array_values($values));
                return 'Category added.';
            }
            execute($db, 'UPDATE categories SET name = ?, description = ?, is_active = ? WHERE category_id = ?',
                [...array_values($values), $id]);
            return 'Category saved.';

        case 'category_delete':
            $id = recordId('id');
            $old = lockedRecord($db, 'categories', $id);
            rules($config, $action, ['old' => $old]);
            if (row($db, 'SELECT product_id FROM products WHERE category_id = ? LIMIT 1', [$id])) {
                throw new DomainException('Move the products to another category before deleting this category.');
            }
            execute($db, 'DELETE FROM categories WHERE category_id = ?', [$id]);
            return 'Category deleted.';

        case 'order_status':
            $id = recordId('id');
            $order = lockedRecord($db, 'orders', $id);
            $target = field('status');
            $allowed = transitions($config)[$order['status']] ?? [];
            if (!in_array($target, $allowed, true)) {
                throw new DomainException('This order status transition is not allowed.');
            }
            rules($config, $action, ['old' => $order, 'new' => ['status' => $target]]);
            if (is_callable($config['order_effects'])) {
                $config['order_effects']($db, $order, $target);
            }
            execute($db, 'UPDATE orders SET status = ? WHERE order_id = ?', [$target, $id]);
            audit($db, $admin, 'order', $id, 'status_change', $order['status'], $target);
            return 'Order status updated.';

        default:
            throw new DomainException('Unknown admin action.');
    }
}
