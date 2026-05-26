<?php

require_once __DIR__ . '/../bootstrap.php';

cafe_require_method('GET');

try {
    $status = cafe_trim(isset($_GET['status']) ? $_GET['status'] : '');
    $where = "WHERE o.created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)";
    $params = array();

    if ($status !== '') {
        $where .= " AND o.status = ?";
        $params[] = $status;
    }

    $pdo = connectDB_pdo_CAFE();
    $stmt = $pdo->prepare("
        SELECT
            o.id,
            o.order_number,
            o.sequence_no,
            o.status,
            o.payment_wallet_type,
            o.department_wallet_id,
            o.auth_method,
            o.total_amount,
            o.remaining_balance_after,
            o.memo,
            o.created_at,
            o.completed_at,
            o.canceled_at,
            e.name AS employee_name,
            e.department AS employee_department,
            e.position AS employee_position,
            w.name AS department_wallet_name
        FROM cafe_orders o
        INNER JOIN cafe_employees e ON e.id = o.employee_id
        LEFT JOIN cafe_department_wallets w ON w.id = o.department_wallet_id
        {$where}
        ORDER BY o.created_at DESC
        LIMIT 100
    ");
    $stmt->execute($params);
    $orders = $stmt->fetchAll();

    if ($orders) {
        $orderIds = array_column($orders, 'id');
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $itemStmt = $pdo->prepare("
            SELECT
                i.order_id,
                i.quantity,
                i.unit_price,
                i.option_text,
                m.name AS menu_name
            FROM cafe_order_items i
            INNER JOIN cafe_menu_items m ON m.id = i.menu_item_id
            WHERE i.order_id IN ({$placeholders})
            ORDER BY i.id ASC
        ");
        $itemStmt->execute($orderIds);
        $items = $itemStmt->fetchAll();
        $itemsByOrder = array();
        foreach ($items as $item) {
            $itemsByOrder[$item['order_id']][] = $item;
        }

        foreach ($orders as &$order) {
            $order['items'] = isset($itemsByOrder[$order['id']]) ? $itemsByOrder[$order['id']] : array();
        }
        unset($order);
    }

    cafe_json_success(array('orders' => $orders));
} catch (Exception $e) {
    cafe_json_error($e->getMessage(), 500);
}
