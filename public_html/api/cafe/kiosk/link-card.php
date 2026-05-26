<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/kiosk.php';

cafe_require_method('POST');

try {
    $body = cafe_read_json();
    $cardUid = cafe_normalize_card_uid(isset($body['cardUid']) ? $body['cardUid'] : '');
    $name = cafe_trim(isset($body['name']) ? $body['name'] : '');
    $phone = cafe_trim(isset($body['phone']) ? $body['phone'] : '');
    $phoneDigits = preg_replace('/[^0-9]/', '', $phone);

    cafe_assert_non_empty($cardUid, '카드 정보가 비어 있습니다.');
    cafe_assert_non_empty($name, '이름을 입력해 주세요.');
    if (strlen($phoneDigits) < 9) {
        cafe_json_error('휴대폰 번호를 정확히 입력해 주세요.', 400);
    }

    $pdo = connectDB_pdo_CAFE();
    $cardId = '';
    $linkAction = 'CARD_LINKED';

    $pdo->beginTransaction();

    try {
        $employeeStmt = $pdo->prepare("
            SELECT id, employee_no, name, department, position
            FROM cafe_employees
            WHERE name = ?
              AND REPLACE(REPLACE(REPLACE(phone, '-', ''), ' ', ''), '.', '') = ?
            LIMIT 1
            FOR UPDATE
        ");
        $employeeStmt->execute(array($name, $phoneDigits));
        $employee = $employeeStmt->fetch();

        if (!$employee) {
            throw new Exception('이름과 휴대폰 번호가 일치하는 직원을 찾지 못했습니다.', 404);
        }

        $cardStmt = $pdo->prepare("
            SELECT id, employee_id, is_active
            FROM cafe_employee_cards
            WHERE uid = ?
            LIMIT 1
            FOR UPDATE
        ");
        $cardStmt->execute(array($cardUid));
        $card = $cardStmt->fetch();

        if ($card && (int) $card['is_active'] === 1 && $card['employee_id'] !== $employee['id']) {
            throw new Exception('이미 다른 직원에게 등록된 사원증입니다.', 409);
        }

        if (!$card) {
            $cardId = cafe_uuid();
            $insertStmt = $pdo->prepare("
                INSERT INTO cafe_employee_cards
                    (id, uid, is_active, employee_id)
                VALUES
                    (?, ?, 1, ?)
            ");
            $insertStmt->execute(array($cardId, $cardUid, $employee['id']));
        } else {
            $cardId = $card['id'];
            if ((int) $card['is_active'] === 1) {
                $linkAction = 'CARD_ALREADY_LINKED';
            } else {
                $linkAction = 'CARD_REACTIVATED';
                $updateStmt = $pdo->prepare("
                    UPDATE cafe_employee_cards
                    SET employee_id = ?,
                        is_active = 1
                    WHERE id = ?
                ");
                $updateStmt->execute(array($employee['id'], $cardId));
            }
        }

        $auditStmt = $pdo->prepare("
            INSERT INTO cafe_audit_logs
                (id, actor_type, actor_id, actor_name, action, target_type, target_id, before_json, after_json)
            VALUES
                (?, 'KIOSK', ?, ?, ?, 'cafe_employee_cards', ?, NULL, ?)
        ");
        $auditStmt->execute(array(
            cafe_uuid(),
            $employee['id'],
            $employee['name'],
            $linkAction,
            $cardId,
            json_encode(array(
                'uid' => $cardUid,
                'employeeId' => $employee['id'],
                'employeeNo' => $employee['employee_no'],
            ), JSON_UNESCAPED_UNICODE),
        ));

        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $data = cafe_find_employee_by_card($pdo, $cardUid);
    if (!$data) {
        cafe_json_error('등록 후 직원 정보를 다시 조회하지 못했습니다.', 500);
    }
    $data['cardLinked'] = true;
    $data['cardUid'] = $cardUid;

    cafe_json_success($data, '사원증이 등록되었습니다.');
} catch (Exception $e) {
    $code = (int) $e->getCode();
    $status = ($code >= 400 && $code <= 599) ? $code : 500;
    cafe_json_error($e->getMessage(), $status);
}
