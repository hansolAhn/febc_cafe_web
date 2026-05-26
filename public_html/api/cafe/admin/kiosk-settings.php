<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/settings.php';

cafe_require_method('POST');

try {
    $pdo = connectDB_pdo_CAFE();
    $body = cafe_read_json();
    cafe_json_success(cafe_save_kiosk_settings($pdo, $body));
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 500);
}
