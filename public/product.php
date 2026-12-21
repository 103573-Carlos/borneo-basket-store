<?php
require __DIR__.'/../config/db.php';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$p = null; $tags = [];
if ($id) {
    $st = db()->prepare('SELECT p.*, c.name AS category FROM products p JOIN categories c USING (category_id)
                         WHERE p.product_id=? AND p.is_available=1 AND c.is_active=1');
    $st->execute([$id]);
    $p = $st->fetch();
}
if ($p) {
    $st = db()->prepare('SELECT t.name FROM tags t JOIN product_tags pt USING (tag_id) WHERE pt.product_id=?');
    $st->execute([$id]);
    $tags = $st->fetchAll(PDO::FETCH_COLUMN);
    $title = $p['name'];
} else {
    http_response_code(404);
}
require __DIR__.'/../includes/header.php';
if (!$p): ?>
<h1>Product not found</h1><p><a href="index.php">Back to all crafts</a></p>
<?php else: ?>
<h1><?= e($p['name']) ?></h1>
<?php if ($p['image_filename']): ?><img class="hero" src="images/<?= e($p['image_filename']) ?>" alt="<?= e($p['name']) ?>"><?php endif ?>
<p><?= e($p['category']) ?> · <?= e($p['ethnic_group']) ?></p>
<p><strong>RM <?= number_format((float)$p['price'], 2) ?></strong> · <?= $p['stock'] > 0 ? (int)$p['stock'].' in stock' : 'Out of stock' ?></p>
<p><?= e($p['description']) ?></p>
<h2>Cultural note</h2><p><?= e($p['cultural_note']) ?></p>
<?php foreach ($tags as $t): ?><span class="tag"><?= e($t) ?></span> <?php endforeach ?>
<!-- Track 5: add-to-cart control goes here; product_id = <?= (int)$p['product_id'] ?> -->
<?php endif;
require __DIR__.'/../includes/footer.php';
