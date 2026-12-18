<?php
/**
 * Admin Analytics Dashboard  (Track 8)
 * Browser -> GET filters -> validation -> prepared SQL -> json_encode -> Chart.js
 */
session_start();

// ---------- 1. Server-side access control ----------
if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');          // adjust to the real login path
    exit;
}
if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('403 Forbidden');
}

require_once '../config/db.php'; // must provide $pdo (ERRMODE_EXCEPTION, display_errors off)
$pdo = db(); // Grab the PDO connection from the helper function

// ---------- helpers ----------
function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function parseDate(string $s): ?DateTime
{
    $d = DateTime::createFromFormat('!Y-m-d', $s);
    return ($d && $d->format('Y-m-d') === $s) ? $d : null;
}

const JSON_SAFE = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

$errors   = [];   // validation messages shown to the admin
$dbFailed = false;

try {
    // Dropdown categories (also used to validate category_id)
    $categories = $pdo->query(
        "SELECT category_id, name FROM categories WHERE is_active = 1 ORDER BY name"
    )->fetchAll(PDO::FETCH_ASSOC);
    $validCategoryIds = array_map('intval', array_column($categories, 'category_id'));

    // ---------- 2. Validate filters (server side) ----------
    $startRaw  = trim($_GET['start_date'] ?? '');
    $endRaw    = trim($_GET['end_date'] ?? '');
    $catRaw    = trim($_GET['category_id'] ?? '');
    $statusRaw = trim($_GET['status'] ?? '');

    $startDate = $endDate = null;
    $categoryId = null;
    $status = null;

    if ($startRaw !== '') {
        $startDate = parseDate($startRaw);
        if (!$startDate) { $errors[] = 'Start date is not a valid date (use YYYY-MM-DD).'; }
    }
    if ($endRaw !== '') {
        $endDate = parseDate($endRaw);
        if (!$endDate) { $errors[] = 'End date is not a valid date (use YYYY-MM-DD).'; }
    }
    if ($startDate && $endDate && $startDate > $endDate) {
        $errors[] = 'Start date must be on or before the end date. Date filter ignored.';
        $startDate = $endDate = null;
    }
    if ($catRaw !== '') {
        if (ctype_digit($catRaw) && in_array((int) $catRaw, $validCategoryIds, true)) {
            $categoryId = (int) $catRaw;
        } else {
            $errors[] = 'Selected category does not exist. Category filter ignored.';
        }
    }
    $allowedStatuses = ['confirmed_processing', 'completed'];
    if ($statusRaw !== '') {
        if (in_array($statusRaw, $allowedStatuses, true)) {
            $status = $statusRaw;
        } else {
            $errors[] = 'Selected order status is not valid. Status filter ignored.';
        }
    }

    // ---------- 3. Build WHERE from validated values only ----------
    $params = [];
    if ($status !== null) {
        $where  = ["o.status = :status"];
        $params[':status'] = $status;
    } else {
        $where = ["o.status IN ('confirmed_processing', 'completed')"];
    }
    if ($startDate) {
        $where[] = "o.created_at >= :start_date";
        $params[':start_date'] = $startDate->format('Y-m-d') . ' 00:00:00';
    }
    if ($endDate) {
        // exclusive upper bound = start of the next day (includes the whole end date)
        $where[] = "o.created_at < :end_date";
        $params[':end_date'] = (clone $endDate)->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    }
    if ($categoryId !== null) {
        $where[] = "p.category_id = :category_id";
        $params[':category_id'] = $categoryId;
    }
    $whereSql = implode(' AND ', $where);

    // ---------- 4. KPIs (respect filters) ----------
    $kpiStmt = $pdo->prepare("
        SELECT
            COUNT(DISTINCT o.order_id) AS total_orders,
            COALESCE(SUM(oi.unit_price_snap * oi.quantity), 0) AS total_revenue,
            COALESCE(SUM(oi.quantity), 0) AS total_units
        FROM orders o
        JOIN order_items oi ON o.order_id = oi.order_id
        JOIN products p     ON oi.product_id = p.product_id
        WHERE $whereSql
    ");
    $kpiStmt->execute($params);
    $kpis = $kpiStmt->fetch(PDO::FETCH_ASSOC);

    // KPIs that are not date/category based
    $totalMembers  = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'member'")->fetchColumn();
    $totalProducts = (int) $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();

    // ---------- 5. Chart data ----------
    // Chart 1: Sales by category
    $catStmt = $pdo->prepare("
        SELECT c.name, SUM(oi.unit_price_snap * oi.quantity) AS sales
        FROM orders o
        JOIN order_items oi ON o.order_id = oi.order_id
        JOIN products p     ON oi.product_id = p.product_id
        JOIN categories c   ON p.category_id = c.category_id
        WHERE $whereSql
        GROUP BY c.category_id, c.name
        ORDER BY sales DESC
    ");
    $catStmt->execute($params);
    $categoryData = $catStmt->fetchAll(PDO::FETCH_ASSOC);

    // Chart 2: Sales over time
    $timeStmt = $pdo->prepare("
        SELECT DATE(o.created_at) AS sale_date,
               SUM(oi.unit_price_snap * oi.quantity) AS daily_sales
        FROM orders o
        JOIN order_items oi ON o.order_id = oi.order_id
        JOIN products p     ON oi.product_id = p.product_id
        WHERE $whereSql
        GROUP BY DATE(o.created_at)
        ORDER BY sale_date ASC
    ");
    $timeStmt->execute($params);
    $timeData = $timeStmt->fetchAll(PDO::FETCH_ASSOC);

    // Chart 3: Sales by ethnic group
    $ethnicStmt = $pdo->prepare("
        SELECT p.ethnic_group,
               SUM(oi.unit_price_snap * oi.quantity) AS ethnic_sales,
               SUM(oi.quantity) AS units_sold
        FROM orders o
        JOIN order_items oi ON o.order_id = oi.order_id
        JOIN products p     ON oi.product_id = p.product_id
        WHERE $whereSql
        GROUP BY p.ethnic_group
        ORDER BY ethnic_sales DESC
    ");
    $ethnicStmt->execute($params);
    $ethnicData = $ethnicStmt->fetchAll(PDO::FETCH_ASSOC);

    // Low-stock alerts (threshold in one place)
    $lowStockLimit = 5;
    $lowStockStmt = $pdo->prepare(
        "SELECT product_id, name, stock
         FROM products
         WHERE stock <= :lim
         ORDER BY stock ASC, name ASC"
    );
    $lowStockStmt->bindValue(':lim', $lowStockLimit, PDO::PARAM_INT);
    $lowStockStmt->execute();
    $lowStock = $lowStockStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('[dashboard] ' . $e->getMessage());   // detail goes to the log only
    $dbFailed = true;
    $categories = $categories ?? [];
    $kpis = ['total_orders' => 0, 'total_revenue' => 0, 'total_units' => 0];
    $totalMembers = $totalProducts = 0;
    $categoryData = $timeData = $ethnicData = $lowStock = [];
    $lowStockLimit = 5;
}

// Chart payload: cast DECIMAL strings to float so Chart.js gets numbers
$chartPayload = [
    'category' => [
        'labels' => array_column($categoryData, 'name'),
        'values' => array_map('floatval', array_column($categoryData, 'sales')),
    ],
    'time' => [
        'labels' => array_column($timeData, 'sale_date'),
        'values' => array_map('floatval', array_column($timeData, 'daily_sales')),
    ],
    'ethnic' => [
        'labels' => array_column($ethnicData, 'ethnic_group'),
        'values' => array_map('floatval', array_column($ethnicData, 'ethnic_sales')),
    ],
];

$statusLabels = [
    'confirmed_processing' => 'Confirmed / Processing',
    'completed'            => 'Completed',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Analytics Dashboard</title>
    <style>
        :root {
            --ink: #1d2433;
            --muted: #5b6478;
            --paper: #f4f5f7;
            --card: #ffffff;
            --line: #d9dce3;
            --indigo: #2b3a67;
            --madder: #a3342f;
            --warn-bg: #fdecea;
            --warn-ink: #8a1f1a;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            color: var(--ink);
            background: var(--paper);
            line-height: 1.5;
        }
        .wrap { max-width: 1200px; margin: 0 auto; padding: 1.25rem; }
        h1 { margin: 0 0 1rem; font-size: 1.6rem; color: var(--indigo); }
        h2 { margin: 0 0 .75rem; font-size: 1.05rem; }

        .panel {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 6px;
            padding: 1rem;
        }
        .filters { display: flex; flex-wrap: wrap; gap: .75rem 1rem; align-items: flex-end; margin-bottom: 1rem; }
        .filters label { display: flex; flex-direction: column; font-size: .85rem; color: var(--muted); }
        .filters input, .filters select {
            margin-top: .25rem; padding: .45rem .5rem; font: inherit; color: var(--ink);
            border: 1px solid var(--line); border-radius: 4px; background: #fff; min-width: 9.5rem;
        }
        .btn {
            padding: .5rem 1rem; font: inherit; border-radius: 4px; cursor: pointer;
            border: 1px solid var(--indigo); background: var(--indigo); color: #fff;
        }
        .btn-link { color: var(--indigo); text-decoration: underline; padding: .5rem 0; }
        :focus-visible { outline: 3px solid #7d93d6; outline-offset: 2px; }

        .alert { padding: .6rem .8rem; border-radius: 4px; margin-bottom: .75rem; background: var(--warn-bg); color: var(--warn-ink); }

        .kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: .75rem; margin-bottom: 1rem; }
        .kpi .label { font-size: .85rem; color: var(--muted); }
        .kpi .value { font-size: 1.5rem; font-weight: 650; color: var(--indigo); }
        .kpi.alert-kpi .value { color: var(--madder); }

        .charts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); gap: 1rem; margin-bottom: 1rem; }
        .charts .wide { grid-column: 1 / -1; }
        .chart-box { position: relative; height: 300px; }
        .empty { color: var(--muted); padding: 2rem 0; text-align: center; }

        .table-scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: .5rem .6rem; border-bottom: 1px solid var(--line); }
        th { font-size: .85rem; color: var(--muted); font-weight: 600; }
        td.num, th.num { text-align: right; }
        .out { color: var(--madder); font-weight: 600; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Admin Analytics Dashboard</h1>

    <?php if ($dbFailed): ?>
        <div class="alert" role="alert">The dashboard data could not be loaded. Please try again, or contact the system owner if it keeps happening.</div>
    <?php endif; ?>
    <?php foreach ($errors as $msg): ?>
        <div class="alert" role="alert"><?= h($msg) ?></div>
    <?php endforeach; ?>

    <!-- FILTER FORM -->
    <form method="GET" action="dashboard.php" class="panel filters">
        <label>Start date
            <input type="date" name="start_date" value="<?= h($startRaw ?? '') ?>">
        </label>
        <label>End date
            <input type="date" name="end_date" value="<?= h($endRaw ?? '') ?>">
        </label>
        <label>Category
            <select name="category_id">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['category_id'] ?>"
                        <?= ((int) ($categoryId ?? 0) === (int) $cat['category_id']) ? 'selected' : '' ?>>
                        <?= h($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Order status
            <select name="status">
                <option value="">Confirmed and completed</option>
                <?php foreach ($statusLabels as $val => $label): ?>
                    <option value="<?= h($val) ?>" <?= (($status ?? null) === $val) ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit" class="btn">Apply filters</button>
        <a class="btn-link" href="dashboard.php">Reset</a>
    </form>

    <!-- KPI CARDS -->
    <section class="kpis" aria-label="Key figures">
        <div class="panel kpi"><div class="label">Total sales</div><div class="value">RM <?= number_format((float) $kpis['total_revenue'], 2) ?></div></div>
        <div class="panel kpi"><div class="label">Transactions</div><div class="value"><?= (int) $kpis['total_orders'] ?></div></div>
        <div class="panel kpi"><div class="label">Units sold</div><div class="value"><?= (int) $kpis['total_units'] ?></div></div>
        <div class="panel kpi"><div class="label">Members</div><div class="value"><?= $totalMembers ?></div></div>
        <div class="panel kpi"><div class="label">Products</div><div class="value"><?= $totalProducts ?></div></div>
        <div class="panel kpi <?= count($lowStock) > 0 ? 'alert-kpi' : '' ?>"><div class="label">Low-stock products</div><div class="value"><?= count($lowStock) ?></div></div>
    </section>

    <!-- CHARTS -->
    <section class="charts" aria-label="Sales charts">
        <div class="panel">
            <h2>Sales by category</h2>
            <?php if ($categoryData): ?>
                <div class="chart-box"><canvas id="categoryChart" role="img" aria-label="Bar chart of sales by category"></canvas></div>
            <?php else: ?>
                <p class="empty">No sales match these filters.</p>
            <?php endif; ?>
        </div>
        <div class="panel">
            <h2>Sales by ethnic group</h2>
            <?php if ($ethnicData): ?>
                <div class="chart-box"><canvas id="ethnicChart" role="img" aria-label="Doughnut chart of sales by ethnic group"></canvas></div>
            <?php else: ?>
                <p class="empty">No sales match these filters.</p>
            <?php endif; ?>
        </div>
        <div class="panel wide">
            <h2>Sales over time</h2>
            <?php if ($timeData): ?>
                <div class="chart-box"><canvas id="timeChart" role="img" aria-label="Line chart of daily sales"></canvas></div>
            <?php else: ?>
                <p class="empty">No sales match these filters.</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- LOW STOCK -->
    <section class="panel">
        <h2>Low-stock products (<?= (int) $lowStockLimit ?> or fewer)</h2>
        <?php if ($lowStock): ?>
            <div class="table-scroll">
                <table>
                    <thead><tr><th>Product</th><th class="num">Stock left</th></tr></thead>
                    <tbody>
                    <?php foreach ($lowStock as $row): ?>
                        <tr>
                            <td><?= h($row['name']) ?></td>
                            <td class="num <?= (int) $row['stock'] === 0 ? 'out' : '' ?>"><?= (int) $row['stock'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="empty">All available products have enough stock.</p>
        <?php endif; ?>
    </section>
</div>

<!-- Chart.js 4.4.7 (MIT) - declare in the Third-Party list -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
    const data = <?= json_encode($chartPayload, JSON_SAFE) ?>;
    const palette = ['#2b3a67', '#a3342f', '#c08a2e', '#2f7f79', '#7a8f5a', '#6b5b95', '#8c6d4f'];
    const rm = (v) => 'RM ' + Number(v).toLocaleString('en-MY', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const tooltipRM = {callbacks: {label: (ctx) => ' ' + rm(ctx.parsed.y ?? ctx.parsed)}};

    const catEl = document.getElementById('categoryChart');
    if (catEl) {
        new Chart(catEl, {
            type: 'bar',
            data: {
                labels: data.category.labels,
                datasets: [{label: 'Sales by category (RM)', data: data.category.values, backgroundColor: '#2b3a67'}]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: {legend: {display: false}, tooltip: tooltipRM},
                scales: {y: {beginAtZero: true, title: {display: true, text: 'Sales (RM)'}}}
            }
        });
    }

    const timeEl = document.getElementById('timeChart');
    if (timeEl) {
        new Chart(timeEl, {
            type: 'line',
            data: {
                labels: data.time.labels,
                datasets: [{label: 'Daily sales (RM)', data: data.time.values, tension: 0.3,
                            borderColor: '#a3342f', backgroundColor: 'rgba(163,52,47,.12)', fill: true, pointRadius: 3}]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: {legend: {display: false}, tooltip: tooltipRM},
                scales: {
                    x: {title: {display: true, text: 'Date'}},
                    y: {beginAtZero: true, title: {display: true, text: 'Sales (RM)'}}
                }
            }
        });
    }

    const ethEl = document.getElementById('ethnicChart');
    if (ethEl) {
        new Chart(ethEl, {
            type: 'doughnut',
            data: {
                labels: data.ethnic.labels,
                datasets: [{label: 'Sales (RM)', data: data.ethnic.values, backgroundColor: palette}]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: {
                    legend: {position: 'bottom'},
                    tooltip: {callbacks: {label: (ctx) => ' ' + ctx.label + ': ' + rm(ctx.parsed)}}
                }
            }
        });
    }
</script>
</body>
</html>