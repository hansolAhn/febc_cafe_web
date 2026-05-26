<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('GET');

try {
    $yearMonth = cafe_trim(isset($_GET['yearMonth']) ? $_GET['yearMonth'] : current_year_month());
    $search = cafe_trim(isset($_GET['search']) ? $_GET['search'] : '');
    if (!preg_match('/^\d{4}-\d{2}$/', $yearMonth)) {
        cafe_json_error('조회 월이 올바르지 않습니다.', 400);
    }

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
            e.id AS employee_id,
            e.employee_no,
            e.name,
            e.department,
            e.position,
            s.id AS status_id,
            s.charge_amount,
            s.granted_points,
            s.used_points,
            s.balance,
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
    $rows = array();
    $summary = array(
        'employeeCount' => 0,
        'chargedCount' => 0,
        'usedPoints' => 0,
        'balance' => 0,
    );

    foreach ($stmt->fetchAll() as $row) {
        $isCharged = (int) $row['is_charged'] === 1;
        $usedPoints = (int) $row['used_points'];
        $balance = (int) $row['balance'];
        $summary['employeeCount'] += 1;
        $summary['chargedCount'] += $isCharged ? 1 : 0;
        $summary['usedPoints'] += $usedPoints;
        $summary['balance'] += $balance;
        $rows[] = array(
            'employeeId' => $row['employee_id'],
            'employeeNo' => $row['employee_no'],
            'name' => $row['name'],
            'department' => $row['department'],
            'position' => $row['position'],
            'statusId' => $row['status_id'],
            'chargeAmount' => (int) $row['charge_amount'],
            'grantedPoints' => (int) $row['granted_points'],
            'usedPoints' => $usedPoints,
            'balance' => $balance,
            'isCharged' => $isCharged,
        );
    }

    cafe_json_success(array(
        'yearMonth' => $yearMonth,
        'summary' => $summary,
        'rows' => $rows,
    ));
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 500);
}
