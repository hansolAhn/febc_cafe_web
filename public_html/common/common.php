<?php

function connectDB_pdo_CAFE()
{
    global $cafe_mysql_host, $cafe_mysql_port, $cafe_mysql_user, $cafe_mysql_pwd, $cafe_mysql_db;

    try {
        $dsn = "mysql:host={$cafe_mysql_host};port={$cafe_mysql_port};dbname={$cafe_mysql_db};charset=utf8mb4";
        return new PDO($dsn, $cafe_mysql_user, $cafe_mysql_pwd, array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ));
    } catch (PDOException $e) {
        throw new Exception('카페 DB 연결에 실패했습니다.');
    }
}

function current_year_month()
{
    return date('Y-m');
}

function calculate_granted_points($position, $chargeAmount)
{
    $juniorPositions = array('사원', '주임', '계장', '대리', '과장');
    $isJunior = in_array($position, $juniorPositions, true);
    $baseChargeAmount = $isJunior ? 20000 : 10000;
    $baseGrantedPoints = $isJunior ? 60000 : 30000;
    $safeAmount = max(0, (int) round($chargeAmount));
    $ratio = min($safeAmount, $baseChargeAmount) / $baseChargeAmount;

    return (int) round($baseGrantedPoints * $ratio);
}
