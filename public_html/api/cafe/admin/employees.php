<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('GET');

try {
    $search = cafe_trim(isset($_GET['search']) ? $_GET['search'] : '');
    $yearMonth = current_year_month();
    $where = 'WHERE 1 = 1';
    $params = array($yearMonth);
    if ($search !== '') {
        $where .= " AND (e.name LIKE ? OR e.department LIKE ? OR e.employee_no LIKE ?)";
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $pdo = connectDB_pdo_CAFE();
    $stmt = $pdo->prepare("
        SELECT
            e.id,
            e.employee_no,
            e.name,
            e.department,
            e.position,
            e.phone,
            s.id AS status_id,
            s.balance,
            s.granted_points,
            s.used_points,
            s.is_charged
        FROM cafe_employees e
        LEFT JOIN cafe_employee_monthly_statuses s
            ON s.employee_id = e.id
           AND s.year_month = ?
        {$where}
        ORDER BY e.department ASC, e.name ASC
        LIMIT 500
    ");
    $stmt->execute($params);
    $employees = $stmt->fetchAll();

    $employeeIds = array_column($employees, 'id');
    $cardsByEmployee = array();
    if (count($employeeIds) > 0) {
        $placeholders = implode(',', array_fill(0, count($employeeIds), '?'));
        $cardStmt = $pdo->prepare("
            SELECT employee_id, uid, is_active
            FROM cafe_employee_cards
            WHERE employee_id IN ({$placeholders})
            ORDER BY created_at DESC
        ");
        $cardStmt->execute($employeeIds);
        foreach ($cardStmt->fetchAll() as $card) {
            $cardsByEmployee[$card['employee_id']][] = array(
                'uid' => $card['uid'],
                'isActive' => (bool) $card['is_active'],
            );
        }
    }

    $rows = array_map(function ($employee) use ($cardsByEmployee) {
        return array(
            'id' => $employee['id'],
            'employeeNo' => $employee['employee_no'],
            'name' => $employee['name'],
            'department' => $employee['department'],
            'position' => $employee['position'],
            'phone' => $employee['phone'],
            'cards' => isset($cardsByEmployee[$employee['id']]) ? $cardsByEmployee[$employee['id']] : array(),
            'monthlyStatus' => $employee['status_id'] ? array(
                'id' => $employee['status_id'],
                'balance' => (int) $employee['balance'],
                'grantedPoints' => (int) $employee['granted_points'],
                'usedPoints' => (int) $employee['used_points'],
                'isCharged' => (bool) $employee['is_charged'],
            ) : null,
        );
    }, $employees);

    cafe_json_success(array('employees' => $rows));
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 500);
}
