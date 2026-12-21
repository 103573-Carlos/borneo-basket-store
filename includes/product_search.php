<?php
declare(strict_types=1);

/**
 * Returns active categories and all tags for filter dropdowns.
 */
function getFilterOptions(PDO $pdo): array
{
    $categories = $pdo->query(
        'SELECT category_id, name FROM categories WHERE is_active = 1 ORDER BY name ASC'
    )->fetchAll();

    $tags = $pdo->query(
        'SELECT tag_id, name FROM tags ORDER BY name ASC'
    )->fetchAll();

    return [
        'categories' => $categories,
        'tags'       => $tags,
    ];
}

/**
 * Escapes LIKE special chars using "!" so input works regardless of sql_mode.
 */
function escapeLike(string $value): string
{
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
}

/**
 * Reads a scalar GET param safely; flags non-scalar inputs (e.g. ?q[]=x).
 */
function readScalarParam(array $params, string $key, array &$warnings): ?string
{
    if (!array_key_exists($key, $params)) {
        return '';
    }
    if (!is_scalar($params[$key])) {
        $warnings[] = "Invalid format for '{$key}'; parameter rejected.";
        return null;
    }
    return trim((string)$params[$key]);
}

/**
 * Runs Track 3 search, filter, sort, and pagination against borneo_basket.
 */
function searchCatalog(PDO $pdo, array $rawParams, int $defaultPerPage = 6): array
{
    $warnings = [];
    $where    = ['p.is_available = 1', 'c.is_active = 1'];
    $bindings = []; // Each entry: [value, PDO::PARAM_*]

    // 1. Keyword search (name, description, ethnic_group, cultural_note)
    $q = readScalarParam($rawParams, 'q', $warnings);
    if ($q === null) {
        $q = '';
    } elseif (mb_strlen($q) > 100) {
        $q = mb_substr($q, 0, 100);
        $warnings[] = 'Search keyword was trimmed to 100 characters.';
    }

    if ($q !== '') {
        $pattern = '%' . escapeLike($q) . '%';
        $where[] = "(p.name LIKE ? ESCAPE '!'
                  OR p.description LIKE ? ESCAPE '!'
                  OR p.ethnic_group LIKE ? ESCAPE '!'
                  OR COALESCE(p.cultural_note, '') LIKE ? ESCAPE '!')";
        $bindings[] = [$pattern, PDO::PARAM_STR];
        $bindings[] = [$pattern, PDO::PARAM_STR];
        $bindings[] = [$pattern, PDO::PARAM_STR];
        $bindings[] = [$pattern, PDO::PARAM_STR];
    }

    // 2. Category filter (empty = all; invalid = matches nothing, matching Track 2)
    $categoryId = null;
    $rawCategory = readScalarParam($rawParams, 'category', $warnings);
    if ($rawCategory === null) {
        $where[] = '1 = 0';
    } elseif ($rawCategory !== '') {
        $validated = filter_var($rawCategory, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($validated !== false) {
            $categoryId = (int)$validated;
            $where[]    = 'p.category_id = ?';
            $bindings[] = [$categoryId, PDO::PARAM_INT];
        } else {
            $warnings[] = 'Invalid category filter; showing no matching crafts.';
            $where[]    = '1 = 0';
        }
    }

    // 3. Tag filter (EXISTS preserves all tags in GROUP_CONCAT and prevents duplicate rows)
    $tagId = null;
    $rawTag = readScalarParam($rawParams, 'tag', $warnings);
    if ($rawTag === null) {
        $where[] = '1 = 0';
    } elseif ($rawTag !== '') {
        $validated = filter_var($rawTag, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($validated !== false) {
            $tagId      = (int)$validated;
            $where[]    = 'EXISTS (
                SELECT 1 FROM product_tags pt_f
                WHERE pt_f.product_id = p.product_id AND pt_f.tag_id = ?
            )';
            $bindings[] = [$tagId, PDO::PARAM_INT];
        } else {
            $warnings[] = 'Invalid tag filter; showing no matching crafts.';
            $where[]    = '1 = 0';
        }
    }

    // 4. Price bounds (matches DECIMAL(7,2) range: 0.00 to 99999.99)
    $minPrice = null;
    $rawMin = readScalarParam($rawParams, 'min_price', $warnings);
    if ($rawMin !== null && $rawMin !== '') {
        $val = filter_var($rawMin, FILTER_VALIDATE_FLOAT);
        if ($val !== false && is_finite($val) && $val >= 0 && $val <= 99999.99) {
            $minPrice = round($val, 2);
        } else {
            $warnings[] = 'Minimum price must be between RM 0.00 and RM 99,999.99; ignored.';
        }
    }

    $maxPrice = null;
    $rawMax = readScalarParam($rawParams, 'max_price', $warnings);
    if ($rawMax !== null && $rawMax !== '') {
        $val = filter_var($rawMax, FILTER_VALIDATE_FLOAT);
        if ($val !== false && is_finite($val) && $val >= 0 && $val <= 99999.99) {
            $maxPrice = round($val, 2);
        } else {
            $warnings[] = 'Maximum price must be between RM 0.00 and RM 99,999.99; ignored.';
        }
    }

    if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) {
        $warnings[] = 'Minimum price exceeded maximum price; values were swapped.';
        [$minPrice, $maxPrice] = [$maxPrice, $minPrice];
    }

    if ($minPrice !== null) {
        $where[]    = 'p.price >= ?';
        $bindings[] = [number_format($minPrice, 2, '.', ''), PDO::PARAM_STR];
    }
    if ($maxPrice !== null) {
        $where[]    = 'p.price <= ?';
        $bindings[] = [number_format($maxPrice, 2, '.', ''), PDO::PARAM_STR];
    }

    // 5. Sort allowlist (default matches Track 2's ORDER BY p.name)
    $allowedSorts = [
        'name_asc'         => 'p.name ASC, p.product_id ASC',
        'price_asc'        => 'p.price ASC, p.name ASC',
        'price_desc'       => 'p.price DESC, p.name ASC',
        'stock_value_desc' => 'stock_value DESC, p.name ASC',
        'tag_count_desc'   => 'tag_count DESC, p.name ASC',
        'stock_desc'       => 'p.stock DESC, p.name ASC',
    ];

    $rawSort = readScalarParam($rawParams, 'sort', $warnings);
    $sort = 'name_asc';
    if ($rawSort !== null && $rawSort !== '') {
        if (array_key_exists($rawSort, $allowedSorts)) {
            $sort = $rawSort;
        } else {
            $warnings[] = 'Unknown sort option; defaulted to Name (A–Z).';
        }
    }
    $orderBySql = $allowedSorts[$sort];

    // 6. Per-page (1–50) and page (>= 1) bounds
    $perPage = $defaultPerPage;
    $rawPerPage = readScalarParam($rawParams, 'per_page', $warnings);
    if ($rawPerPage !== null && $rawPerPage !== '') {
        $validated = filter_var($rawPerPage, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 50],
        ]);
        if ($validated !== false) {
            $perPage = (int)$validated;
        } else {
            $warnings[] = "Items per page must be between 1 and 50; defaulted to {$defaultPerPage}.";
        }
    }

    $requestedPage = 1;
    $rawPage = readScalarParam($rawParams, 'page', $warnings);
    if ($rawPage === null) {
        $requestedPage = 1;
    } elseif ($rawPage !== '') {
        $validated = filter_var($rawPage, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($validated !== false) {
            $requestedPage = (int)$validated;
        } else {
            $warnings[] = 'Page number must be a positive integer; defaulted to page 1.';
            $requestedPage = 1;
        }
    }

    $whereSql = implode(' AND ', $where);

    // 7. Count matching products (before LIMIT/OFFSET)
    $countSql = "
        SELECT COUNT(DISTINCT p.product_id)
        FROM products p
        INNER JOIN categories c ON p.category_id = c.category_id
        WHERE {$whereSql}
    ";
    $countSt = $pdo->prepare($countSql);
    foreach ($bindings as $i => [$val, $type]) {
        $countSt->bindValue($i + 1, $val, $type);
    }
    $countSt->execute();
    $totalItems = (int)$countSt->fetchColumn();

    $totalPages  = max(1, (int)ceil($totalItems / $perPage));
    $currentPage = $requestedPage;

    if ($currentPage > $totalPages) {
        $warnings[]  = "Requested page {$currentPage} exceeds total pages ({$totalPages}); showing page {$totalPages}.";
        $currentPage = $totalPages;
    }
    $offset = ($currentPage - 1) * $perPage;

    // 8. Main JOIN query with calculated columns (strict ONLY_FULL_GROUP_BY safe)
    $dataSql = "
        SELECT
            p.product_id,
            p.category_id,
            c.name AS category_name,
            p.name,
            p.description,
            p.price,
            p.stock,
            p.image_filename,
            p.is_available,
            p.ethnic_group,
            p.cultural_note,
            COALESCE(GROUP_CONCAT(DISTINCT t.name ORDER BY t.name SEPARATOR ', '), '') AS tag_list,
            COUNT(DISTINCT t.tag_id) AS tag_count,
            ROUND(p.price * p.stock, 2) AS stock_value,
            CASE
                WHEN p.stock = 0 THEN 'Out of stock'
                WHEN p.stock <= 5 THEN 'Low stock'
                ELSE 'In stock'
            END AS stock_status
        FROM products p
        INNER JOIN categories c ON p.category_id = c.category_id
        LEFT JOIN product_tags pt ON p.product_id = pt.product_id
        LEFT JOIN tags t ON pt.tag_id = t.tag_id
        WHERE {$whereSql}
        GROUP BY
            p.product_id,
            p.category_id,
            c.name,
            p.name,
            p.description,
            p.price,
            p.stock,
            p.image_filename,
            p.is_available,
            p.ethnic_group,
            p.cultural_note
        ORDER BY {$orderBySql}
        LIMIT ? OFFSET ?
    ";

    $dataSt = $pdo->prepare($dataSql);
    $pos = 1;
    foreach ($bindings as [$val, $type]) {
        $dataSt->bindValue($pos++, $val, $type);
    }
    $dataSt->bindValue($pos++, $perPage, PDO::PARAM_INT);
    $dataSt->bindValue($pos, $offset, PDO::PARAM_INT);
    $dataSt->execute();

    return [
        'items' => $dataSt->fetchAll(),
        'filters' => [
            'q'         => $q,
            'category'  => $categoryId,
            'tag'       => $tagId,
            'min_price' => $minPrice,
            'max_price' => $maxPrice,
            'sort'      => $sort,
        ],
        'pagination' => [
            'current_page'   => $currentPage,
            'requested_page' => $requestedPage,
            'per_page'       => $perPage,
            'total_items'    => $totalItems,
            'total_pages'    => $totalPages,
            'has_prev'       => $currentPage > 1,
            'has_next'       => $currentPage < $totalPages,
        ],
        'warnings' => $warnings,
    ];
}
