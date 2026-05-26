<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/settings.php';

cafe_require_method('GET');

try {
    $pdo = connectDB_pdo_CAFE();
    cafe_json_success(cafe_get_kiosk_settings($pdo));
} catch (Exception $e) {
    cafe_json_success(cafe_default_kiosk_settings());
}
