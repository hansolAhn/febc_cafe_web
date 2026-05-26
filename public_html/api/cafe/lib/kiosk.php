<?php

function cafe_get_active_menus(PDO $pdo)
{
    $stmt = $pdo->query("
        SELECT
            id,
            name,
            category,
            price,
            description,
            image_url,
            is_sold_out
        FROM cafe_menu_items
        WHERE is_active = 1
          AND is_hidden = 0
          AND is_deleted = 0
        ORDER BY category ASC, name ASC
    ");

    return $stmt->fetchAll();
}

function cafe_lookup_central_pid_by_card_uid($cardUid)
{
    if (!function_exists('curl_init')) {
        throw new Exception('중앙 사원증 조회를 위해 PHP cURL 확장이 필요합니다.', 502);
    }

    $apiUrl = 'https://febcapi-is.febc.net/groupware/nfc_pid_api.php';
    $payload = json_encode(array(
        'uid_hex' => $cardUid,
    ), JSON_UNESCAPED_UNICODE);

    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_PROXY => '',
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'Content-Length: ' . strlen($payload),
        ),
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 5,
    ));

    $responseBody = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($responseBody === false) {
        throw new Exception('중앙 사원증 API 호출에 실패했습니다: ' . $curlError, 502);
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        throw new Exception('중앙 사원증 API HTTP 오류: ' . $httpCode, 502);
    }

    $decoded = json_decode((string) $responseBody, true);
    if (!is_array($decoded)) {
        throw new Exception('중앙 사원증 API 응답이 JSON 형식이 아닙니다.', 502);
    }

    $pid = '';
    if (isset($decoded['pid'])) {
        $pid = cafe_trim($decoded['pid']);
    } elseif (isset($decoded['employee_pid'])) {
        $pid = cafe_trim($decoded['employee_pid']);
    } elseif (isset($decoded['employee']) && is_array($decoded['employee']) && isset($decoded['employee']['pid'])) {
        $pid = cafe_trim($decoded['employee']['pid']);
    }

    return $pid;
}

function cafe_pick_central_value($array, $key, $default = '')
{
    if (!is_array($array) || !isset($array[$key])) {
        return $default;
    }

    $value = cafe_trim($array[$key]);
    return $value !== '' ? $value : $default;
}

function cafe_lookup_central_employee_by_pid($pid)
{
    if (!function_exists('curl_init')) {
        throw new Exception('중앙 직원 조회를 위해 PHP cURL 확장이 필요합니다.', 502);
    }

    $apiUrl = 'https://febcapi-is.febc.net/groupware/emp_info_api.php';
    $payload = json_encode(array(
        'trace' => 'by_pid',
        'pid' => $pid,
    ), JSON_UNESCAPED_UNICODE);

    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_PROXY => '',
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'Content-Length: ' . strlen($payload),
        ),
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 10,
    ));

    $responseBody = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($responseBody === false) {
        throw new Exception('중앙 직원 API 호출에 실패했습니다: ' . $curlError, 502);
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        throw new Exception('중앙 직원 API HTTP 오류: ' . $httpCode, 502);
    }

    $decoded = json_decode((string) $responseBody, true);
    if (!is_array($decoded)) {
        throw new Exception('중앙 직원 API 응답이 JSON 형식이 아닙니다.', 502);
    }

    if ((isset($decoded['ok']) && $decoded['ok'] !== true) || (isset($decoded['found']) && $decoded['found'] !== true)) {
        return null;
    }

    $employee = isset($decoded['employee']) && is_array($decoded['employee']) ? $decoded['employee'] : array();
    $name = cafe_pick_central_value($employee, 'name', cafe_pick_central_value($decoded, 'name'));

    if ($name === '') {
        return null;
    }

    return array(
        'employeeNo' => cafe_pick_central_value($decoded, 'pid', $pid),
        'name' => $name,
        'department' => cafe_pick_central_value($employee, 'dept', cafe_pick_central_value($employee, 'department', '미지정')),
        'position' => cafe_pick_central_value($employee, 'title', cafe_pick_central_value($employee, 'position', '미지정')),
        'phone' => preg_replace('/[^0-9]/', '', cafe_pick_central_value($employee, 'phone')),
    );
}

function cafe_find_employee_row_by_employee_no(PDO $pdo, $employeeNo, $forUpdate = false)
{
    $sql = "
        SELECT id, employee_no, name, department, position
        FROM cafe_employees
        WHERE employee_no = ?
        LIMIT 1
    ";
    if ($forUpdate) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute(array($employeeNo));

    return $stmt->fetch();
}

function cafe_create_employee_from_central(PDO $pdo, array $centralEmployee)
{
    $employeeId = cafe_uuid();
    $stmt = $pdo->prepare("
        INSERT INTO cafe_employees
            (id, employee_no, name, department, position, phone)
        VALUES
            (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute(array(
        $employeeId,
        $centralEmployee['employeeNo'],
        $centralEmployee['name'],
        $centralEmployee['department'] !== '' ? $centralEmployee['department'] : '미지정',
        $centralEmployee['position'] !== '' ? $centralEmployee['position'] : '미지정',
        $centralEmployee['phone'] !== '' ? $centralEmployee['phone'] : null,
    ));

    $auditStmt = $pdo->prepare("
        INSERT INTO cafe_audit_logs
            (id, actor_type, actor_id, actor_name, action, target_type, target_id, before_json, after_json)
        VALUES
            (?, 'SYSTEM', ?, ?, 'CENTRAL_EMPLOYEE_CREATED', 'cafe_employees', ?, NULL, ?)
    ");
    $auditStmt->execute(array(
        cafe_uuid(),
        $employeeId,
        $centralEmployee['name'],
        $employeeId,
        json_encode($centralEmployee, JSON_UNESCAPED_UNICODE),
    ));

    return array(
        'id' => $employeeId,
        'employee_no' => $centralEmployee['employeeNo'],
        'name' => $centralEmployee['name'],
        'department' => $centralEmployee['department'] !== '' ? $centralEmployee['department'] : '미지정',
        'position' => $centralEmployee['position'] !== '' ? $centralEmployee['position'] : '미지정',
    );
}

function cafe_cache_card_for_employee(PDO $pdo, $cardUid, $employeeId, $employeeName, $employeeNo, $actionPrefix)
{
    $cardStmt = $pdo->prepare("
        SELECT id, employee_id, is_active
        FROM cafe_employee_cards
        WHERE uid = ?
        LIMIT 1
        FOR UPDATE
    ");
    $cardStmt->execute(array($cardUid));
    $card = $cardStmt->fetch();

    if ($card && (int) $card['is_active'] === 1 && $card['employee_id'] !== $employeeId) {
        throw new Exception('중앙 사원증 정보와 카페 카드 등록 정보가 일치하지 않습니다.', 409);
    }

    $cardId = '';
    $action = $actionPrefix . '_CARD_LINKED';

    if (!$card) {
        $cardId = cafe_uuid();
        $insertStmt = $pdo->prepare("
            INSERT INTO cafe_employee_cards
                (id, uid, is_active, employee_id)
            VALUES
                (?, ?, 1, ?)
        ");
        $insertStmt->execute(array($cardId, $cardUid, $employeeId));
    } else {
        $cardId = $card['id'];
        if ((int) $card['is_active'] === 1) {
            $action = $actionPrefix . '_CARD_ALREADY_LINKED';
        } else {
            $action = $actionPrefix . '_CARD_REACTIVATED';
            $updateStmt = $pdo->prepare("
                UPDATE cafe_employee_cards
                SET employee_id = ?,
                    is_active = 1
                WHERE id = ?
            ");
            $updateStmt->execute(array($employeeId, $cardId));
        }
    }

    $auditStmt = $pdo->prepare("
        INSERT INTO cafe_audit_logs
            (id, actor_type, actor_id, actor_name, action, target_type, target_id, before_json, after_json)
        VALUES
            (?, 'SYSTEM', ?, ?, ?, 'cafe_employee_cards', ?, NULL, ?)
    ");
    $auditStmt->execute(array(
        cafe_uuid(),
        $employeeId,
        $employeeName,
        $action,
        $cardId,
        json_encode(array(
            'uid' => $cardUid,
            'employeeId' => $employeeId,
            'employeeNo' => $employeeNo,
        ), JSON_UNESCAPED_UNICODE),
    ));

    return $cardId;
}

function cafe_find_employee_by_card(PDO $pdo, $cardUid)
{
    $yearMonth = current_year_month();

    $stmt = $pdo->prepare("
        SELECT
            e.id,
            e.employee_no,
            e.name,
            e.department,
            e.position,
            s.id AS monthly_status_id,
            s.year_month,
            s.charge_amount,
            s.granted_points,
            s.used_points,
            s.balance,
            s.is_charged
        FROM cafe_employee_cards c
        INNER JOIN cafe_employees e ON e.id = c.employee_id
        LEFT JOIN cafe_employee_monthly_statuses s
            ON s.employee_id = e.id
           AND s.year_month = ?
        WHERE c.uid = ?
          AND c.is_active = 1
        LIMIT 1
    ");
    $stmt->execute(array($yearMonth, $cardUid));
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    $employeeId = $row['id'];

    $favoriteStmt = $pdo->prepare("
        SELECT m.id, m.name, m.category, m.price, m.description, m.image_url, m.is_sold_out
        FROM cafe_favorite_menus f
        INNER JOIN cafe_menu_items m ON m.id = f.menu_item_id
        WHERE f.employee_id = ?
          AND m.is_active = 1
          AND m.is_hidden = 0
          AND m.is_deleted = 0
        ORDER BY f.created_at DESC
    ");
    $favoriteStmt->execute(array($employeeId));

    $orderStmt = $pdo->prepare("
        SELECT
            o.id,
            o.order_number,
            o.sequence_no,
            o.total_amount,
            o.remaining_balance_after,
            o.status,
            o.created_at
        FROM cafe_orders o
        WHERE o.employee_id = ?
          AND o.status <> 'CANCELED'
          AND o.created_at >= CONCAT(?, '-01 00:00:00')
        ORDER BY o.created_at DESC
        LIMIT 20
    ");
    $orderStmt->execute(array($employeeId, $yearMonth));

    $walletStmt = $pdo->prepare("
        SELECT
            w.id,
            w.name,
            w.department,
            w.year_month,
            w.charge_amount,
            w.granted_points,
            w.used_points,
            w.balance
        FROM cafe_department_wallet_members wm
        INNER JOIN cafe_department_wallets w ON w.id = wm.wallet_id
        WHERE wm.employee_id = ?
          AND wm.can_use = 1
          AND w.is_active = 1
          AND (w.year_month IS NULL OR w.year_month = ?)
        ORDER BY w.name ASC
    ");
    $walletStmt->execute(array($employeeId, $yearMonth));
    $departmentWallets = array_map(function ($wallet) {
        return array(
            'id' => $wallet['id'],
            'name' => $wallet['name'],
            'department' => $wallet['department'],
            'yearMonth' => $wallet['year_month'],
            'chargeAmount' => (int) $wallet['charge_amount'],
            'grantedPoints' => (int) $wallet['granted_points'],
            'usedPoints' => (int) $wallet['used_points'],
            'balance' => (int) $wallet['balance'],
        );
    }, $walletStmt->fetchAll());

    return array(
        'employee' => array(
            'id' => $row['id'],
            'employeeNo' => $row['employee_no'],
            'name' => $row['name'],
            'department' => $row['department'],
            'position' => $row['position'],
        ),
        'monthlyStatus' => $row['monthly_status_id'] ? array(
            'id' => $row['monthly_status_id'],
            'yearMonth' => $row['year_month'],
            'isCharged' => (bool) $row['is_charged'],
            'grantedPoints' => (int) $row['granted_points'],
            'usedPoints' => (int) $row['used_points'],
            'balance' => (int) $row['balance'],
        ) : null,
        'departmentWallets' => $departmentWallets,
        'favorites' => $favoriteStmt->fetchAll(),
        'menus' => cafe_get_active_menus($pdo),
        'monthOrders' => $orderStmt->fetchAll(),
        'needsPointSetup' => !$row['monthly_status_id'],
    );
}

function cafe_find_employee_by_card_or_central(PDO $pdo, $cardUid)
{
    $data = cafe_find_employee_by_card($pdo, $cardUid);
    if ($data) {
        $data['cardSource'] = 'CAFE_CACHE';
        return $data;
    }

    $centralPid = cafe_lookup_central_pid_by_card_uid($cardUid);
    if ($centralPid === '') {
        return null;
    }

    $pdo->beginTransaction();
    $employeeAutoCreated = false;

    try {
        $employee = cafe_find_employee_row_by_employee_no($pdo, $centralPid, true);
        if (!$employee) {
            $centralEmployee = cafe_lookup_central_employee_by_pid($centralPid);
            if (!$centralEmployee) {
                $pdo->rollBack();
                throw new Exception('중앙 사원증은 확인됐지만 직원 기본정보를 가져오지 못했습니다.', 502);
            }

            $employee = cafe_create_employee_from_central($pdo, $centralEmployee);
            $employeeAutoCreated = true;
        }

        cafe_cache_card_for_employee(
            $pdo,
            $cardUid,
            $employee['id'],
            $employee['name'],
            $employee['employee_no'],
            'CENTRAL'
        );

        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $data = cafe_find_employee_by_card($pdo, $cardUid);
    if (!$data) {
        throw new Exception('중앙 사원증 확인 후 직원 정보를 다시 조회하지 못했습니다.', 500);
    }

    $data['cardSource'] = 'CENTRAL_API';
    $data['centralPid'] = $centralPid;
    $data['employeeAutoCreated'] = $employeeAutoCreated;
    $data['needsPointSetup'] = !$data['monthlyStatus'];

    return $data;
}

function cafe_find_employee_by_name_phone(PDO $pdo, $name, $phone)
{
    $yearMonth = current_year_month();
    $normalizedPhone = preg_replace('/[^0-9]/', '', $phone);

    $stmt = $pdo->prepare("
        SELECT
            e.id,
            e.employee_no,
            e.name,
            e.department,
            e.position,
            s.id AS monthly_status_id,
            s.year_month,
            s.charge_amount,
            s.granted_points,
            s.used_points,
            s.balance,
            s.is_charged
        FROM cafe_employees e
        LEFT JOIN cafe_employee_monthly_statuses s
            ON s.employee_id = e.id
           AND s.year_month = ?
        WHERE e.name = ?
          AND REPLACE(REPLACE(REPLACE(e.phone, '-', ''), ' ', ''), '.', '') = ?
        LIMIT 1
    ");
    $stmt->execute(array($yearMonth, $name, $normalizedPhone));
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    $employeeId = $row['id'];

    $walletStmt = $pdo->prepare("
        SELECT
            w.id,
            w.name,
            w.department,
            w.year_month,
            w.charge_amount,
            w.granted_points,
            w.used_points,
            w.balance
        FROM cafe_department_wallet_members wm
        INNER JOIN cafe_department_wallets w ON w.id = wm.wallet_id
        WHERE wm.employee_id = ?
          AND wm.can_use = 1
          AND w.is_active = 1
          AND (w.year_month IS NULL OR w.year_month = ?)
        ORDER BY w.name ASC
    ");
    $walletStmt->execute(array($employeeId, $yearMonth));

    return array(
        'employee' => array(
            'id' => $row['id'],
            'employeeNo' => $row['employee_no'],
            'name' => $row['name'],
            'department' => $row['department'],
            'position' => $row['position'],
        ),
        'monthlyStatus' => $row['monthly_status_id'] ? array(
            'id' => $row['monthly_status_id'],
            'yearMonth' => $row['year_month'],
            'isCharged' => (bool) $row['is_charged'],
            'grantedPoints' => (int) $row['granted_points'],
            'usedPoints' => (int) $row['used_points'],
            'balance' => (int) $row['balance'],
        ) : null,
        'departmentWallets' => array_map(function ($wallet) {
            return array(
                'id' => $wallet['id'],
                'name' => $wallet['name'],
                'department' => $wallet['department'],
                'yearMonth' => $wallet['year_month'],
                'chargeAmount' => (int) $wallet['charge_amount'],
                'grantedPoints' => (int) $wallet['granted_points'],
                'usedPoints' => (int) $wallet['used_points'],
                'balance' => (int) $wallet['balance'],
            );
        }, $walletStmt->fetchAll()),
        'favorites' => array(),
        'menus' => cafe_get_active_menus($pdo),
        'monthOrders' => array(),
        'authMethod' => 'NO_CARD',
        'needsPointSetup' => !$row['monthly_status_id'],
    );
}
