<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('POST');

try {
    $body = cafe_read_json();
    $employeeId = cafe_trim(isset($body['employeeId']) ? $body['employeeId'] : '');
    $yearMonth = cafe_trim(isset($body['yearMonth']) ? $body['yearMonth'] : current_year_month());
    $chargeAmount = cafe_int(isset($body['chargeAmount']) ? $body['chargeAmount'] : 0);
    $grantedPoints = cafe_int(isset($body['grantedPoints']) ? $body['grantedPoints'] : 0);
    $isCharged = !empty($body['isCharged']) ? 1 : 0;

    cafe_assert_non_empty($employeeId, '직원 ID가 필요합니다.');
    if (!preg_match('/^\d{4}-\d{2}$/', $yearMonth)) {
        cafe_json_error('충전 월이 올바르지 않습니다.', 400);
    }
    if ($chargeAmount < 0 || $grantedPoints < 0) {
        cafe_json_error('충전 값이 올바르지 않습니다.', 400);
    }

    $pdo = connectDB_pdo_CAFE();
    $pdo->beginTransaction();

    $employeeStmt = $pdo->prepare("SELECT id, position FROM cafe_employees WHERE id = ? LIMIT 1 FOR UPDATE");
    $employeeStmt->execute(array($employeeId));
    $employee = $employeeStmt->fetch();
    if (!$employee) {
        throw new Exception('직원을 찾을 수 없습니다.');
    }
    if ($grantedPoints === 0 && $chargeAmount > 0) {
        $grantedPoints = calculate_granted_points($employee['position'], $chargeAmount);
    }

    $statusStmt = $pdo->prepare("
        SELECT id, used_points, balance
        FROM cafe_employee_monthly_statuses
        WHERE employee_id = ?
          AND year_month = ?
        LIMIT 1
        FOR UPDATE
    ");
    $statusStmt->execute(array($employeeId, $yearMonth));
    $status = $statusStmt->fetch();
    $usedPoints = $status ? (int) $status['used_points'] : 0;
    $nextBalance = max($grantedPoints - $usedPoints, 0);

    if ($status) {
        $updateStmt = $pdo->prepare("
            UPDATE cafe_employee_monthly_statuses
            SET charge_amount = ?,
                granted_points = ?,
                balance = ?,
                is_charged = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        $updateStmt->execute(array($chargeAmount, $grantedPoints, $nextBalance, $isCharged, $status['id']));
        $statusId = $status['id'];
    } else {
        $statusId = cafe_uuid();
        $insertStmt = $pdo->prepare("
            INSERT INTO cafe_employee_monthly_statuses
                (id, employee_id, year_month, charge_amount, granted_points, used_points, balance, is_charged)
            VALUES
                (?, ?, ?, ?, ?, 0, ?, ?)
        ");
        $insertStmt->execute(array($statusId, $employeeId, $yearMonth, $chargeAmount, $grantedPoints, $nextBalance, $isCharged));
    }

    $ledgerStmt = $pdo->prepare("
        INSERT INTO cafe_point_ledgers
            (id, employee_id, wallet_type, monthly_status_id, type, amount, reason, before_balance, after_balance)
        VALUES
            (?, ?, 'PERSONAL', ?, 'ADJUST', ?, ?, ?, ?)
    ");
    $ledgerStmt->execute(array(
        cafe_uuid(),
        $employeeId,
        $statusId,
        $grantedPoints,
        '관리자 월 포인트 충전/수정',
        $status ? (int) $status['balance'] : 0,
        $nextBalance,
    ));

    $pdo->commit();

    cafe_json_success(array(
        'statusId' => $statusId,
        'balance' => $nextBalance,
        'grantedPoints' => $grantedPoints,
    ));
} catch (Exception $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    cafe_json_error($e->getMessage(), 400);
}
