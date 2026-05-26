<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/kiosk.php';

cafe_require_method('POST');

try {
    $body = cafe_read_json();
    $name = cafe_trim(isset($body['name']) ? $body['name'] : '');
    $phone = cafe_trim(isset($body['phone']) ? $body['phone'] : '');
    $phoneDigits = preg_replace('/[^0-9]/', '', $phone);

    cafe_assert_non_empty($name, '이름을 입력해 주세요.');
    if (strlen($phoneDigits) < 9) {
        cafe_json_error('휴대폰 번호를 정확히 입력해 주세요.', 400);
    }

    $pdo = connectDB_pdo_CAFE();
    $data = cafe_find_employee_by_name_phone($pdo, $name, $phoneDigits);

    if (!$data) {
        cafe_json_error('이름과 휴대폰 번호가 일치하는 직원을 찾지 못했습니다.', 404);
    }

    cafe_json_success($data);
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 500);
}

