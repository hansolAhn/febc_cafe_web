<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/order.php';

cafe_require_method('POST');

try {
    $body = cafe_read_json();
    $pdo = connectDB_pdo_CAFE();
    $result = cafe_create_kiosk_order($pdo, $body);

    cafe_json_success($result, '주문이 완료되었습니다.');
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 400);
}

