<?php

function cafe_next_order_sequence(PDO $pdo)
{
    $stmt = $pdo->query("SELECT COALESCE(MAX(sequence_no), 0) + 1 AS next_sequence_no FROM cafe_orders FOR UPDATE");
    $row = $stmt->fetch();

    return (int) $row['next_sequence_no'];
}

function cafe_create_kiosk_order(PDO $pdo, $params)
{
    $employeeId = cafe_trim(isset($params['employeeId']) ? $params['employeeId'] : '');
    $cardUid = cafe_trim(isset($params['cardUid']) ? $params['cardUid'] : '');
    $clientRequestId = cafe_trim(isset($params['clientRequestId']) ? $params['clientRequestId'] : '');
    $walletType = strtoupper(cafe_trim(isset($params['walletType']) ? $params['walletType'] : 'PERSONAL'));
    $walletId = cafe_trim(isset($params['walletId']) ? $params['walletId'] : '');
    $authMethod = strtoupper(cafe_trim(isset($params['authMethod']) ? $params['authMethod'] : 'CARD'));
    $memo = cafe_trim(isset($params['memo']) ? $params['memo'] : '');
    $items = isset($params['items']) && is_array($params['items']) ? $params['items'] : array();

    if ($employeeId === '') {
        throw new Exception('직원 정보가 필요합니다.');
    }
    if (!in_array($authMethod, array('CARD', 'NO_CARD'), true)) {
        throw new Exception('인증 방식이 올바르지 않습니다.');
    }
    if ($authMethod === 'CARD' && $cardUid === '') {
        throw new Exception('카드 정보가 필요합니다.');
    }
    if ($clientRequestId === '') {
        throw new Exception('요청 식별자가 필요합니다.');
    }
    if (count($items) < 1) {
        throw new Exception('주문할 메뉴가 없습니다.');
    }
    if (!in_array($walletType, array('PERSONAL', 'DEPARTMENT'), true)) {
        throw new Exception('결제 포인트 유형이 올바르지 않습니다.');
    }

    $pdo->beginTransaction();

    try {
        $existingStmt = $pdo->prepare("
            SELECT id, order_number, remaining_balance_after
            FROM cafe_orders
            WHERE client_request_id = ?
            LIMIT 1
        ");
        $existingStmt->execute(array($clientRequestId));
        $existing = $existingStmt->fetch();
        if ($existing) {
            $pdo->commit();
            return array(
                'orderId' => $existing['id'],
                'orderNumber' => $existing['order_number'],
                'nextBalance' => (int) $existing['remaining_balance_after'],
                'duplicated' => true,
            );
        }

        if ($authMethod === 'CARD') {
            $employeeStmt = $pdo->prepare("
                SELECT e.id, e.name
                FROM cafe_employee_cards c
                INNER JOIN cafe_employees e ON e.id = c.employee_id
                WHERE c.uid = ?
                  AND c.is_active = 1
                  AND e.id = ?
                LIMIT 1
                FOR UPDATE
            ");
            $employeeStmt->execute(array($cardUid, $employeeId));
        } else {
            $employeeStmt = $pdo->prepare("
                SELECT e.id, e.name
                FROM cafe_employees e
                WHERE e.id = ?
                LIMIT 1
                FOR UPDATE
            ");
            $employeeStmt->execute(array($employeeId));
        }
        $employee = $employeeStmt->fetch();
        if (!$employee) {
            throw new Exception('직원 정보를 확인하지 못했습니다.');
        }

        $monthlyStatus = null;
        $departmentWallet = null;

        if ($walletType === 'PERSONAL') {
            $statusStmt = $pdo->prepare("
                SELECT id, balance, used_points, is_charged
                FROM cafe_employee_monthly_statuses
                WHERE employee_id = ?
                  AND year_month = ?
                LIMIT 1
                FOR UPDATE
            ");
            $statusStmt->execute(array($employeeId, current_year_month()));
            $monthlyStatus = $statusStmt->fetch();
            if (!$monthlyStatus || (int) $monthlyStatus['is_charged'] !== 1) {
                throw new Exception('이번 달 충전 내역이 없습니다.');
            }
        } else {
            if ($walletId === '') {
                throw new Exception('부서 포인트 정보가 필요합니다.');
            }

            $walletStmt = $pdo->prepare("
                SELECT w.id, w.balance, w.used_points
                FROM cafe_department_wallet_members wm
                INNER JOIN cafe_department_wallets w ON w.id = wm.wallet_id
                WHERE wm.employee_id = ?
                  AND wm.wallet_id = ?
                  AND wm.can_use = 1
                  AND w.is_active = 1
                  AND (w.year_month IS NULL OR w.year_month = ?)
                LIMIT 1
                FOR UPDATE
            ");
            $walletStmt->execute(array($employeeId, $walletId, current_year_month()));
            $departmentWallet = $walletStmt->fetch();
            if (!$departmentWallet) {
                throw new Exception('사용 가능한 부서 포인트가 아닙니다.');
            }
        }

        $menuIds = array();
        foreach ($items as $item) {
            $menuItemId = cafe_trim(isset($item['menuItemId']) ? $item['menuItemId'] : '');
            $quantity = cafe_int(isset($item['quantity']) ? $item['quantity'] : 0);
            if ($menuItemId === '' || $quantity < 1) {
                throw new Exception('주문 항목이 올바르지 않습니다.');
            }
            $menuIds[] = $menuItemId;
        }
        $menuIds = array_values(array_unique($menuIds));

        $placeholders = implode(',', array_fill(0, count($menuIds), '?'));
        $menuStmt = $pdo->prepare("
            SELECT id, name, price, is_active, is_hidden, is_sold_out, is_deleted
            FROM cafe_menu_items
            WHERE id IN ({$placeholders})
            FOR UPDATE
        ");
        $menuStmt->execute($menuIds);
        $menuRows = $menuStmt->fetchAll();

        if (count($menuRows) !== count($menuIds)) {
            throw new Exception('일부 메뉴를 찾을 수 없습니다.');
        }

        $menuMap = array();
        foreach ($menuRows as $menu) {
            if ((int) $menu['is_sold_out'] === 1) {
                throw new Exception('품절된 메뉴입니다.');
            }
            if ((int) $menu['is_active'] !== 1 || (int) $menu['is_hidden'] === 1 || (int) $menu['is_deleted'] === 1) {
                throw new Exception('주문할 수 없는 메뉴가 포함되어 있습니다.');
            }
            $menuMap[$menu['id']] = $menu;
        }

        $totalAmount = 0;
        foreach ($items as $item) {
            $menuItemId = cafe_trim($item['menuItemId']);
            $quantity = cafe_int($item['quantity']);
            $totalAmount += ((int) $menuMap[$menuItemId]['price']) * $quantity;
        }

        if ($totalAmount <= 0) {
            throw new Exception('주문 금액이 올바르지 않습니다.');
        }

        $currentBalance = $walletType === 'PERSONAL'
            ? (int) $monthlyStatus['balance']
            : (int) $departmentWallet['balance'];
        if ($currentBalance < $totalAmount) {
            throw new Exception('포인트가 부족합니다.');
        }

        $sequenceNo = cafe_next_order_sequence($pdo);
        $orderNumber = str_pad((string) $sequenceNo, 3, '0', STR_PAD_LEFT);
        $nextBalance = $currentBalance - $totalAmount;
        $orderId = cafe_uuid();

        $orderStmt = $pdo->prepare("
            INSERT INTO cafe_orders
                (id, client_request_id, order_number, sequence_no, employee_id, monthly_status_id, department_wallet_id, payment_wallet_type, auth_method, card_uid, total_amount, remaining_balance_after, memo)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $orderStmt->execute(array(
            $orderId,
            $clientRequestId,
            $orderNumber,
            $sequenceNo,
            $employeeId,
            $walletType === 'PERSONAL' ? $monthlyStatus['id'] : null,
            $walletType === 'DEPARTMENT' ? $departmentWallet['id'] : null,
            $walletType,
            $authMethod,
            $authMethod === 'CARD' ? $cardUid : null,
            $totalAmount,
            $nextBalance,
            $memo !== '' ? $memo : null,
        ));

        $itemStmt = $pdo->prepare("
            INSERT INTO cafe_order_items
                (id, order_id, menu_item_id, quantity, unit_price, option_text)
            VALUES
                (?, ?, ?, ?, ?, ?)
        ");
        foreach ($items as $item) {
            $menuItemId = cafe_trim($item['menuItemId']);
            $quantity = cafe_int($item['quantity']);
            $optionText = cafe_trim(isset($item['optionText']) ? $item['optionText'] : '');
            $itemStmt->execute(array(
                cafe_uuid(),
                $orderId,
                $menuItemId,
                $quantity,
                (int) $menuMap[$menuItemId]['price'],
                $optionText !== '' ? $optionText : null,
            ));
        }

        if ($walletType === 'PERSONAL') {
            $statusUpdateStmt = $pdo->prepare("
                UPDATE cafe_employee_monthly_statuses
                SET used_points = used_points + ?,
                    balance = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $statusUpdateStmt->execute(array($totalAmount, $nextBalance, $monthlyStatus['id']));
        } else {
            $walletUpdateStmt = $pdo->prepare("
                UPDATE cafe_department_wallets
                SET used_points = used_points + ?,
                    balance = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $walletUpdateStmt->execute(array($totalAmount, $nextBalance, $departmentWallet['id']));
        }

        $ledgerStmt = $pdo->prepare("
            INSERT INTO cafe_point_ledgers
                (id, employee_id, wallet_type, monthly_status_id, department_wallet_id, order_id, type, amount, reason, before_balance, after_balance)
            VALUES
                (?, ?, ?, ?, ?, ?, 'USE', ?, '키오스크 주문 차감', ?, ?)
        ");
        $ledgerStmt->execute(array(
            cafe_uuid(),
            $employeeId,
            $walletType,
            $walletType === 'PERSONAL' ? $monthlyStatus['id'] : null,
            $walletType === 'DEPARTMENT' ? $departmentWallet['id'] : null,
            $orderId,
            -$totalAmount,
            $currentBalance,
            $nextBalance,
        ));

        $pdo->commit();

        return array(
            'orderId' => $orderId,
            'orderNumber' => $orderNumber,
            'nextBalance' => $nextBalance,
            'duplicated' => false,
        );
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
