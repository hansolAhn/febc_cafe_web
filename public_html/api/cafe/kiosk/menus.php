<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/kiosk.php';

cafe_require_method('GET');

try {
    $pdo = connectDB_pdo_CAFE();
    cafe_json_success(array(
        'menus' => cafe_get_active_menus($pdo),
    ));
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 500);
}

