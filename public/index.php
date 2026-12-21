<?php

require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/product_search.php';

$pdo           = db();
$filterOptions = getFilterOptions($pdo);
$result        = searchCatalog($pdo, $_GET, 6);

$products   = $result['items'];
$filters    = $result['filters'];
$pagination = $result['pagination'];
$warnings   = $result['warnings'];

function buildCatalogUrl(int $targetPage, array $filters, int $perPage): string
{
    $params = [];
    if ($filters['q'] !== '') {
        $params['q'] = $filters['q'];
    }
    if ($filters['category'] !== null) {
        $params['category'] = $filters['category'];
    }
    if ($filters['tag'] !== null) {
        $params['tag'] = $filters['tag'];
    }
    if ($filters['min_price'] !== null) {
        $params['min_price'] = number_format($filters['min_price'], 2, '.', '');
    }
    if ($filters['max_price'] !== null) {
        $params['max_price'] = number_format($filters['max_price'], 2, '.', '');
    }
    if ($filters['sort'] !== 'name_asc') {
        $params['sort'] = $filters['sort'];
    }
    if ($perPage !== 6) {
        $params['per_page'] = $perPage;
    }
    $params['page'] = $targetPage;

    return 'index.php?' . http_build_query($params);
}

require __DIR__ . '/../includes/header.php';
?>
<h1>Sarawak Crafts</h1>

<form method="get" action="index.php" class="filter-bar">
    <input type="text" name="q" placeholder="Search craft, ethnic group..." value="<?= e($filters['q']) ?>">

    <select name="category" aria-label="Category">
        <option value="">All Categories</option>
        <?php foreach ($filterOptions['categories'] as $cat): ?>
            <option value="<?= (int)$cat['category_id'] ?>" <?= $filters['category'] === (int)$cat['category_id'] ? 'selected' : '' ?>>
                <?= e($cat['name']) ?>
            </option>
        <?php endforeach ?>
    </select>

    <select name="tag" aria-label="Tag">
        <option value="">All Tags</option>
        <?php foreach ($filterOptions['tags'] as $tag): ?>
            <option value="<?= (int)$tag['tag_id'] ?>" <?= $filters['tag'] === (int)$tag['tag_id'] ? 'selected' : '' ?>>
                <?= e($tag['name']) ?>
            </option>
        <?php endforeach ?>
    </select>

    <input type="number" name="min_price" step="0.01" min="0" max="99999.99" placeholder="Min RM"
           value="<?= $filters['min_price'] !== null ? e(number_format($filters['min_price'], 2, '.', '')) : '' ?>">

    <input type="number" name="max_price" step="0.01" min="0" max="99999.99" placeholder="Max RM"
           value="<?= $filters['max_price'] !== null ? e(number_format($filters['max_price'], 2, '.', '')) : '' ?>">

    <select name="sort" aria-label="Sort by">
        <option value="name_asc" <?= $filters['sort'] === 'name_asc' ? 'selected' : '' ?>>Name (A–Z)</option>
        <option value="price_asc" <?= $filters['sort'] === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
        <option value="price_desc" <?= $filters['sort'] === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
        <option value="stock_value_desc" <?= $filters['sort'] === 'stock_value_desc' ? 'selected' : '' ?>>Stock Value (High–Low)</option>
        <option value="tag_count_desc" <?= $filters['sort'] === 'tag_count_desc' ? 'selected' : '' ?>>Most Tags</option>
        <option value="stock_desc" <?= $filters['sort'] === 'stock_desc' ? 'selected' : '' ?>>Stock Quantity</option>
    </select>

    <button type="submit">Apply</button>
    <a href="index.php">Reset</a>
</form>

<?php if ($warnings): ?>
    <ul class="notice">
        <?php foreach ($warnings as $w): ?>
            <li><?= e($w) ?></li>
        <?php endforeach ?>
    </ul>
<?php endif ?>

<p class="result-meta">
    Showing <?= count($products) ?> of <?= $pagination['total_items'] ?> available craft(s)
    — Page <?= $pagination['current_page'] ?> of <?= $pagination['total_pages'] ?>
</p>

<?php if (!$products): ?>
    <p>No crafts found. <a href="index.php">See all</a></p>
<?php else: ?>
    <div class="grid">
        <?php foreach ($products as $p): ?>
            <a class="card" href="product.php?id=<?= (int)$p['product_id'] ?>">
                <?php if ($p['image_filename']): ?>
                    <img src="images/<?= e($p['image_filename']) ?>" alt="<?= e($p['name']) ?>">
                <?php else: ?>
                    <div class="noimg">No image yet</div>
                <?php endif ?>
                <h2><?= e($p['name']) ?></h2>
                <p><?= e($p['category_name']) ?> · <?= e($p['ethnic_group']) ?></p>
                <strong>RM <?= number_format((float)$p['price'], 2) ?></strong>
                <small><?= e($p['stock_status']) ?> (<?= (int)$p['stock'] ?>) · Stock value: RM <?= number_format((float)$p['stock_value'], 2) ?></small>
                <?php if ($p['tag_list'] !== ''): ?>
                    <small>Tags: <?= e($p['tag_list']) ?> (<?= (int)$p['tag_count'] ?>)</small>
                <?php endif ?>
            </a>
        <?php endforeach ?>
    </div>

    <?php if ($pagination['total_pages'] > 1): ?>
        <nav class="pagination" aria-label="Pagination">
            <?php if ($pagination['has_prev']): ?>
                <a href="<?= e(buildCatalogUrl($pagination['current_page'] - 1, $filters, $pagination['per_page'])) ?>">Prev</a>
            <?php endif ?>

            <?php for ($i = 1; $i <= $pagination['total_pages']; $i++): ?>
                <?php if ($i === $pagination['current_page']): ?>
                    <span class="active"><?= $i ?></span>
                <?php else: ?>
                    <a href="<?= e(buildCatalogUrl($i, $filters, $pagination['per_page'])) ?>"><?= $i ?></a>
                <?php endif ?>
            <?php endfor ?>

            <?php if ($pagination['has_next']): ?>
                <a href="<?= e(buildCatalogUrl($pagination['current_page'] + 1, $filters, $pagination['per_page'])) ?>">Next</a>
            <?php endif ?>
        </nav>
    <?php endif ?>
<?php endif ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>

require __DIR__.'/../config/db.php';
$sql = 'SELECT p.* FROM products p JOIN categories c USING (category_id)
        WHERE p.is_available=1 AND c.is_active=1';
$params = [];
if (isset($_GET['category'])) {
    $id = filter_var($_GET['category'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $sql .= ' AND p.category_id=?';
    $params[] = $id ?: 0;   // invalid input matches nothing
}
$st = db()->prepare($sql.' ORDER BY p.name');
$st->execute($params);
$products = $st->fetchAll();
require __DIR__.'/../includes/header.php';
?>
<h1>Sarawak Crafts</h1>
<?php if (!$products): ?><p>No crafts found. <a href="index.php">See all</a></p><?php endif ?>
<div class="grid">
<?php foreach ($products as $p): ?>
<a class="card" href="product.php?id=<?= (int)$p['product_id'] ?>">
  <?php if ($p['image_filename']): ?><img src="images/<?= e($p['image_filename']) ?>" alt="<?= e($p['name']) ?>">
  <?php else: ?><div class="noimg">No image yet</div><?php endif ?>
  <h2><?= e($p['name']) ?></h2>
  <p><?= e($p['ethnic_group']) ?></p>
  <strong>RM <?= number_format((float)$p['price'], 2) ?></strong>
</a>
<?php endforeach ?>
</div>
<?php require __DIR__.'/../includes/footer.php';

