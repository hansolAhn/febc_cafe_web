<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('POST');

try {
    $body = cafe_read_json();
    $orderId = cafe_trim(isset($body['orderId']) ? $body['orderId'] : '');
    $reason = cafe_trim(isset($body['reason']) ? $body['reason'] : '주문 취소');

    cafe_assert_non_empty($orderId, '주문 ID가 필요합니다.');

    $pdo = connectDB_pdo_CAFE();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT
            o.id,
            o.employee_id,
            o.monthly_status_id,
            o.department_wallet_id,
            o.payment_wallet_type,
            o.total_amount,
            o.status,
            s.balance AS personal_balance,
            s.used_points AS personal_used_points,
            w.balance AS department_balance,
            w.used_points AS department_used_points
        FROM cafe_orders o
        LEFT JOIN cafe_employee_monthly_statuses s ON s.id = o.monthly_status_id
        LEFT JOIN cafe_department_wallets w ON w.id = o.department_wallet_id
        WHERE o.id = ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute(array($orderId));
    $order = $stmt->fetch();

    if (!$order) {
        throw new Exception('주문을 찾을 수 없습니다.');
    }
    if ($order['status'] === 'CANCELED') {
        throw new Exception('이미 취소된 주문입니다.');
    }

    $walletType = $order['payment_wallet_type'] === 'DEPARTMENT' ? 'DEPARTMENT' : 'PERSONAL';
    $beforeBalance = $walletType === 'PERSONAL'
        ? (int) $order['personal_balance']
        : (int) $order['department_balance'];
    $beforeUsedPoints = $walletType === 'PERSONAL'
        ? (int) $order['personal_used_points']
        : (int) $order['department_used_points'];
    $nextBalance = $beforeBalance + ((int) $order['total_amount']);
    $nextUsedPoints = max($beforeUsedPoints - ((int) $order['total_amount']), 0);

    $orderStmt = $pdo->prepare("
        UPDATE cafe_orders
        SET status = 'CANCELED',
            canceled_at = NOW(),
            canceled_reason = ?,
            updated_at = NOW()
        WHERE id = ?
    ");
    $orderStmt->execute(array($reason, $orderId));

    if ($walletType === 'PERSONAL') {
        $statusStmt = $pdo->prepare("
            UPDATE cafe_employee_monthly_statuses
            SET balance = ?,
                used_points = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        $statusStmt->execute(array($nextBalance, $nextUsedPoints, $order['monthly_status_id']));
    } else {
        $walletStmt = $pdo->prepare("
            UPDATE cafe_department_wallets
            SET balance = ?,
                used_points = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        $walletStmt->execute(array($nextBalance, $nextUsedPoints, $order['department_wallet_id']));
    }

    $ledgerStmt = $pdo->prepare("
        INSERT INTO cafe_point_ledgers
            (id, employee_id, wallet_type, monthly_status_id, department_wallet_id, order_id, type, amount, reason, before_balance, after_balance)
        VALUES
            (?, ?, ?, ?, ?, ?, 'RESTORE', ?, ?, ?, ?)
    ");
    $ledgerStmt->execute(array(
        cafe_uuid(),
        $order['employee_id'],
        $walletType,
        $walletType === 'PERSONAL' ? $order['monthly_status_id'] : null,
        $walletType === 'DEPARTMENT' ? $order['department_wallet_id'] : null,
        $orderId,
        (int) $order['total_amount'],
        $reason,
        $beforeBalance,
        $nextBalance,
    ));

    $pdo->commit();

    cafe_json_success(array(
        'nextBalance' => $nextBalance,
        'nextUsedPoints' => $nextUsedPoints,
    ));
} catch (Exception $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    cafe_json_error($e->getMessage(), 400);
}
