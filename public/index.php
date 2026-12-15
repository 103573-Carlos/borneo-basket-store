<?php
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
