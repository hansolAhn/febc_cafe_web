<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('POST');

$maxBytes = 5 * 1024 * 1024;
$allowedTypes = array(
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
);

if (!isset($_FILES['heroImage']) || !is_array($_FILES['heroImage'])) {
    cafe_json_error('업로드할 사진을 선택해 주세요.', 400);
}

$file = $_FILES['heroImage'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    cafe_json_error('사진 업로드에 실패했습니다.', 400);
}

if ($file['size'] > $maxBytes) {
    cafe_json_error('사진은 5MB 이하만 업로드할 수 있습니다.', 400);
}

$imageInfo = getimagesize($file['tmp_name']);
if ($imageInfo === false || !isset($allowedTypes[$imageInfo['mime']])) {
    cafe_json_error('JPG, PNG, WEBP 사진만 업로드할 수 있습니다.', 400);
}

$uploadDir = realpath(__DIR__ . '/../../../uploads');
if ($uploadDir === false) {
    $uploadDir = __DIR__ . '/../../../uploads';
    if (!mkdir($uploadDir, 0755, true)) {
        cafe_json_error('업로드 폴더를 만들 수 없습니다.', 500);
    }
    $uploadDir = realpath($uploadDir);
}

$kioskDir = $uploadDir . DIRECTORY_SEPARATOR . 'kiosk';
if (!is_dir($kioskDir) && !mkdir($kioskDir, 0755, true)) {
    cafe_json_error('키오스크 이미지 폴더를 만들 수 없습니다.', 500);
}

$extension = $allowedTypes[$imageInfo['mime']];
$fileName = 'hero-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
$targetPath = $kioskDir . DIRECTORY_SEPARATOR . $fileName;

if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
    cafe_json_error('업로드한 사진을 저장할 수 없습니다.', 500);
}

cafe_json_success(array(
    'heroImageUrl' => '/uploads/kiosk/' . $fileName,
));
