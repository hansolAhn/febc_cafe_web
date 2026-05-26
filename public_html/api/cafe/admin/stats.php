<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('GET');

try {
    $yearMonth = cafe_trim(isset($_GET['yearMonth']) ? $_GET['yearMonth'] : current_year_month());
    if (!preg_match('/^\d{4}-\d{2}$/', $yearMonth)) {
        cafe_json_error('조회 월이 올바르지 않습니다.', 400);
    }

    $pdo = connectDB_pdo_CAFE();
    $summaryStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS order_count,
            SUM(CASE WHEN status = 'COMPLETED' THEN 1 ELSE 0 END) AS completed_count,
            SUM(CASE WHEN status = 'CANCELED' THEN 1 ELSE 0 END) AS canceled_count,
            COALESCE(SUM(CASE WHEN status <> 'CANCELED' THEN total_amount ELSE 0 END), 0) AS total_amount
        FROM cafe_orders
        WHERE created_at >= CONCAT(?, '-01 00:00:00')
          AND created_at < DATE_ADD(CONCAT(?, '-01 00:00:00'), INTERVAL 1 MONTH)
    ");
    $summaryStmt->execute(array($yearMonth, $yearMonth));
    $summaryRow = $summaryStmt->fetch();

    $menuStmt = $pdo->prepare("
        SELECT
            m.name AS menu_name,
            COALESCE(i.option_text, '') AS option_text,
            SUM(i.quantity) AS quantity
        FROM cafe_order_items i
        INNER JOIN cafe_orders o ON o.id = i.order_id
        INNER JOIN cafe_menu_items m ON m.id = i.menu_item_id
        WHERE o.status <> 'CANCELED'
          AND o.created_at >= CONCAT(?, '-01 00:00:00')
          AND o.created_at < DATE_ADD(CONCAT(?, '-01 00:00:00'), INTERVAL 1 MONTH)
        GROUP BY m.name, COALESCE(i.option_text, '')
        ORDER BY quantity DESC, m.name ASC
        LIMIT 100
    ");
    $menuStmt->execute(array($yearMonth, $yearMonth));

    $orderStmt = $pdo->prepare("
        SELECT
            o.order_number,
            o.status,
            o.total_amount,
            o.created_at,
            e.name AS employee_name
        FROM cafe_orders o
        INNER JOIN cafe_employees e ON e.id = o.employee_id
        WHERE o.created_at >= CONCAT(?, '-01 00:00:00')
          AND o.created_at < DATE_ADD(CONCAT(?, '-01 00:00:00'), INTERVAL 1 MONTH)
        ORDER BY o.created_at DESC
        LIMIT 50
    ");
    $orderStmt->execute(array($yearMonth, $yearMonth));

    cafe_json_success(array(
        'summary' => array(
            'orderCount' => (int) $summaryRow['order_count'],
            'completedCount' => (int) $summaryRow['completed_count'],
            'canceledCount' => (int) $summaryRow['canceled_count'],
            'totalAmount' => (int) $summaryRow['total_amount'],
        ),
        'menuStats' => array_map(function ($row) {
            return array(
                'menuName' => $row['menu_name'],
                'optionText' => $row['option_text'],
                'quantity' => (int) $row['quantity'],
            );
        }, $menuStmt->fetchAll()),
        'orders' => $orderStmt->fetchAll(),
    ));
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 500);
}
