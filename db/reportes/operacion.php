<?php

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../pedidos/consultas.php';

function getReportInventoryStatus(): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->query('SELECT * FROM ingredientes ORDER BY cantidad_stock ASC, nombre ASC');
    $rows = $stmt->fetchAll();

    // Calcular alerta, diferencia y cobertura en PHP para mantener simple la consulta
    foreach ($rows as &$row) {
        $stock = (float)$row['cantidad_stock'];
        $min   = (float)$row['stock_minimo'];

        $row['bajo_stock'] = ($stock <= $min) ? 1 : 0;
        $row['diferencia'] = $stock - $min;

        if ($min > 0) {
            $row['cobertura_pct'] = round(($stock / $min) * 100, 1);
        } else {
            $row['cobertura_pct'] = ($stock > 0) ? 100.0 : 0.0;
        }
    }

    return $rows;
}

function getReportOrdersHistory(?string $status = null, ?string $from = null, ?string $to = null): array
{
    return getAllOrders($status, $from, $to);
}
