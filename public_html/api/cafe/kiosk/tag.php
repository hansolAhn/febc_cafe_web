<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/kiosk.php';

cafe_require_method('POST');

try {
    $body = cafe_read_json();
    $cardUid = cafe_normalize_card_uid(isset($body['cardUid']) ? $body['cardUid'] : '');

    cafe_assert_non_empty($cardUid, '카드 정보가 비어 있습니다.');

    $pdo = connectDB_pdo_CAFE();
    $data = cafe_find_employee_by_card_or_central($pdo, $cardUid);

    if (!$data) {
        cafe_json_error('등록되지 않은 카드입니다.', 404);
    }

    cafe_json_success($data);
} catch (Exception $e) {
    $code = (int) $e->getCode();
    $status = ($code >= 400 && $code <= 599) ? $code : 500;
    cafe_json_error($e->getMessage(), $status);
}
