<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('POST');

try {
    $body = cafe_read_json();
    $orderId = cafe_trim(isset($body['orderId']) ? $body['orderId'] : '');
    $status = strtoupper(cafe_trim(isset($body['status']) ? $body['status'] : ''));
    $allowed = array('NEW', 'PREPARING', 'COMPLETED');

    cafe_assert_non_empty($orderId, '주문 ID가 필요합니다.');
    if (!in_array($status, $allowed, true)) {
        cafe_json_error('주문 상태가 올바르지 않습니다.', 400);
    }

    $pdo = connectDB_pdo_CAFE();
    $stmt = $pdo->prepare("
        UPDATE cafe_orders
        SET status = ?,
            completed_at = CASE WHEN ? = 'COMPLETED' THEN NOW() ELSE NULL END,
            updated_at = NOW()
        WHERE id = ?
          AND status <> 'CANCELED'
    ");
    $stmt->execute(array($status, $status, $orderId));

    cafe_json_success(array('updated' => $stmt->rowCount() > 0));
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 500);
}

