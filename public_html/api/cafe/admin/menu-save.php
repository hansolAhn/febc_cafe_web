<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('POST');

try {
    $body = cafe_read_json();
    $id = cafe_trim(isset($body['id']) ? $body['id'] : '');
    $name = cafe_trim(isset($body['name']) ? $body['name'] : '');
    $category = cafe_trim(isset($body['category']) ? $body['category'] : '');
    $price = cafe_int(isset($body['price']) ? $body['price'] : 0);
    $description = cafe_trim(isset($body['description']) ? $body['description'] : '');
    $imageUrl = cafe_trim(isset($body['imageUrl']) ? $body['imageUrl'] : '');
    $isSoldOut = !empty($body['isSoldOut']) ? 1 : 0;
    $isHidden = !empty($body['isHidden']) ? 1 : 0;

    cafe_assert_non_empty($name, '메뉴명을 입력해 주세요.');
    cafe_assert_non_empty($category, '카테고리를 입력해 주세요.');
    if ($price < 0) {
        cafe_json_error('가격이 올바르지 않습니다.', 400);
    }

    $pdo = connectDB_pdo_CAFE();
    if ($id === '') {
        $id = cafe_uuid();
        $stmt = $pdo->prepare("
            INSERT INTO cafe_menu_items
                (id, name, category, price, description, image_url, is_hidden, is_sold_out)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute(array(
            $id,
            $name,
            $category,
            $price,
            $description !== '' ? $description : null,
            $imageUrl !== '' ? $imageUrl : null,
            $isHidden,
            $isSoldOut,
        ));
    } else {
        $stmt = $pdo->prepare("
            UPDATE cafe_menu_items
            SET name = ?,
                category = ?,
                price = ?,
                description = ?,
                image_url = ?,
                is_hidden = ?,
                is_sold_out = ?,
                updated_at = NOW()
            WHERE id = ?
              AND is_deleted = 0
        ");
        $stmt->execute(array(
            $name,
            $category,
            $price,
            $description !== '' ? $description : null,
            $imageUrl !== '' ? $imageUrl : null,
            $isHidden,
            $isSoldOut,
            $id,
        ));
    }

    cafe_json_success(array('id' => $id));
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 400);
}
