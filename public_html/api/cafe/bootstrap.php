<?php

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

date_default_timezone_set('Asia/Seoul');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

require_once __DIR__ . '/../../common/var.php';
require_once __DIR__ . '/../../common/common.php';

function cafe_json_success($data = null, $message = '')
{
    echo json_encode(array(
        'ok' => true,
        'data' => $data,
        'message' => $message,
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

function cafe_json_error($message, $status = 400, $data = null)
{
    http_response_code($status);
    echo json_encode(array(
        'ok' => false,
        'data' => $data,
        'message' => $message,
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

function cafe_require_method($method)
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        cafe_json_error($method . ' 요청만 허용됩니다.', 405);
    }
}

function cafe_read_json()
{
    $rawInput = file_get_contents('php://input');
    if ($rawInput === false || trim($rawInput) === '') {
        return array();
    }

    $data = json_decode($rawInput, true);
    if (!is_array($data)) {
        cafe_json_error('JSON 요청 본문이 올바르지 않습니다.', 400);
    }

    return $data;
}

function cafe_trim($value)
{
    return trim((string) $value);
}

function cafe_normalize_card_uid($value)
{
    $uid = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', (string) $value));
    if ($uid === '' || strlen($uid) % 2 !== 0) {
        return '';
    }

    return $uid;
}

function cafe_int($value, $default = 0)
{
    if ($value === null || $value === '') {
        return $default;
    }

    return (int) $value;
}

function cafe_assert_non_empty($value, $message)
{
    if (trim((string) $value) === '') {
        cafe_json_error($message, 400);
    }
}

function cafe_uuid()
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}
