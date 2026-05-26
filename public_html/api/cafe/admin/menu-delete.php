<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('POST');

try {
    $body = cafe_read_json();
    $menuId = cafe_trim(isset($body['menuId']) ? $body['menuId'] : '');
    cafe_assert_non_empty($menuId, '메뉴 ID가 필요합니다.');

    $pdo = connectDB_pdo_CAFE();
    $stmt = $pdo->prepare("
        UPDATE cafe_menu_items
        SET is_deleted = 1,
            is_active = 0,
            updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute(array($menuId));

    cafe_json_success(array('deleted' => $stmt->rowCount() > 0));
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 400);
}
