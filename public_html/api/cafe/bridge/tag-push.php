<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('POST');

try {
    $body = cafe_read_json();
    $kioskId = cafe_trim(isset($body['kioskId']) ? $body['kioskId'] : 'main');
    $cardUid = cafe_normalize_card_uid(isset($body['cardUid']) ? $body['cardUid'] : '');
    $source = substr(cafe_trim(isset($body['source']) ? $body['source'] : 'CAFE_PC_BRIDGE'), 0, 80);
    $bridgeVersion = substr(cafe_trim(isset($body['bridgeVersion']) ? $body['bridgeVersion'] : ''), 0, 80);

    cafe_assert_non_empty($kioskId, '키오스크 정보가 비어 있습니다.');
    cafe_assert_non_empty($cardUid, '카드 정보가 비어 있습니다.');

    $pdo = connectDB_pdo_CAFE();
    $pdo->beginTransaction();

    try {
        $expireStmt = $pdo->prepare("
            UPDATE cafe_kiosk_tag_events
            SET status = 'EXPIRED'
            WHERE status = 'NEW'
              AND expires_at <= NOW()
        ");
        $expireStmt->execute();

        $duplicateStmt = $pdo->prepare("
            SELECT id
            FROM cafe_kiosk_tag_events
            WHERE kiosk_id = ?
              AND card_uid = ?
              AND created_at >= DATE_SUB(NOW(), INTERVAL 2 SECOND)
            ORDER BY created_at DESC
            LIMIT 1
            FOR UPDATE
        ");
        $duplicateStmt->execute(array($kioskId, $cardUid));
        $duplicate = $duplicateStmt->fetch();

        if ($duplicate) {
            $pdo->commit();
            cafe_json_success(array(
                'eventId' => $duplicate['id'],
                'duplicated' => true,
            ));
        }

        $eventId = cafe_uuid();
        $insertStmt = $pdo->prepare("
            INSERT INTO cafe_kiosk_tag_events
                (id, kiosk_id, card_uid, source, bridge_version, status, expires_at)
            VALUES
                (?, ?, ?, ?, ?, 'NEW', DATE_ADD(NOW(), INTERVAL 15 SECOND))
        ");
        $insertStmt->execute(array(
            $eventId,
            $kioskId,
            $cardUid,
            $source !== '' ? $source : null,
            $bridgeVersion !== '' ? $bridgeVersion : null,
        ));

        $pdo->commit();

        cafe_json_success(array(
            'eventId' => $eventId,
            'duplicated' => false,
        ));
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 500);
}
