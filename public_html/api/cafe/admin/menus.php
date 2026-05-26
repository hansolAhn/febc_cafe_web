<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('GET');

try {
    $pdo = connectDB_pdo_CAFE();
    $stmt = $pdo->query("
        SELECT
            id,
            name,
            category,
            price,
            description,
            image_url,
            is_hidden,
            is_sold_out,
            is_active
        FROM cafe_menu_items
        WHERE is_deleted = 0
        ORDER BY category ASC, name ASC
    ");

    cafe_json_success(array('menus' => $stmt->fetchAll()));
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 500);
}
