<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('GET');

try {
    $kioskId = cafe_trim(isset($_GET['kioskId']) ? $_GET['kioskId'] : 'main');
    cafe_assert_non_empty($kioskId, '키오스크 정보가 비어 있습니다.');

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

        $eventStmt = $pdo->prepare("
            SELECT
                id,
                kiosk_id,
                card_uid,
                source,
                bridge_version,
                created_at,
                expires_at
            FROM cafe_kiosk_tag_events
            WHERE kiosk_id = ?
              AND status = 'NEW'
              AND expires_at > NOW()
            ORDER BY created_at DESC
            LIMIT 1
            FOR UPDATE
        ");
        $eventStmt->execute(array($kioskId));
        $event = $eventStmt->fetch();

        if (!$event) {
            $pdo->commit();
            cafe_json_success(array('event' => null));
        }

        $consumeStmt = $pdo->prepare("
            UPDATE cafe_kiosk_tag_events
            SET status = 'CONSUMED',
                consumed_at = NOW()
            WHERE id = ?
        ");
        $consumeStmt->execute(array($event['id']));

        $dropOlderStmt = $pdo->prepare("
            UPDATE cafe_kiosk_tag_events
            SET status = 'EXPIRED'
            WHERE kiosk_id = ?
              AND status = 'NEW'
              AND id <> ?
              AND created_at <= ?
        ");
        $dropOlderStmt->execute(array($kioskId, $event['id'], $event['created_at']));

        $pdo->commit();

        cafe_json_success(array(
            'event' => array(
                'id' => $event['id'],
                'kioskId' => $event['kiosk_id'],
                'cardUid' => $event['card_uid'],
                'source' => $event['source'],
                'bridgeVersion' => $event['bridge_version'],
                'createdAt' => $event['created_at'],
                'expiresAt' => $event['expires_at'],
            ),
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
