<!doctype html>
<html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Borneo Basket') ?></title>
<link rel="stylesheet" href="css/style.css"></head><body>
<header><a class="brand" href="index.php"><img src="images/logo.png" alt=""> Borneo Basket</a><nav>
<?php foreach (db()->query('SELECT category_id,name FROM categories WHERE is_active=1 ORDER BY name') as $c): ?>
<a href="index.php?category=<?= (int)$c['category_id'] ?>"><?= e($c['name']) ?></a>
<?php endforeach ?>
</nav></header><main>
