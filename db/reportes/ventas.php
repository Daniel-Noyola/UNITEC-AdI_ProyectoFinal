<?php

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/filtros.php';

function getReportSalesByPeriod(?string $from = null, ?string $to = null): array
{
    $pdo = getDbConnection();
    [$where, $params] = buildPaidDateFilter($from, $to, 'pedidos');

    $stmt = $pdo->prepare(
        "SELECT DATE(fecha_cierre) AS periodo,
                COUNT(id_pedido) AS total_pedidos,
                SUM(total) AS total_ventas,
                AVG(total) AS ticket_promedio
         FROM pedidos
         WHERE $where AND fecha_cierre IS NOT NULL
         GROUP BY DATE(fecha_cierre)
         ORDER BY periodo DESC"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getReportTopDishes(?string $from = null, ?string $to = null): array
{
    $pdo = getDbConnection();
    [$where, $params] = buildPaidDateFilter($from, $to, 'p');

    $stmt = $pdo->prepare(
        "SELECT pl.id_platillo, pl.nombre, pl.categoria, pl.precio,
                SUM(d.cantidad) AS unidades_vendidas,
                SUM(d.subtotal) AS importe_total
         FROM detalle_pedido d
         JOIN pedidos p ON d.id_pedido = p.id_pedido
         JOIN platillos pl ON d.id_platillo = pl.id_platillo
         WHERE $where
         GROUP BY pl.id_platillo, pl.nombre, pl.categoria, pl.precio
         ORDER BY unidades_vendidas DESC, importe_total DESC"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getReportTopClients(?string $from = null, ?string $to = null): array
{
    $pdo = getDbConnection();
    [$where, $params] = buildPaidDateFilter($from, $to, 'p');

    $stmt = $pdo->prepare(
        "SELECT u.id_usuario, u.nombre, u.correo, u.telefono,
                COUNT(p.id_pedido) AS total_pedidos,
                SUM(p.total) AS total_gastado,
                MAX(p.fecha_cierre) AS ultima_compra
         FROM pedidos p
         JOIN usuarios u ON p.id_usuario = u.id_usuario
         WHERE $where
         GROUP BY u.id_usuario, u.nombre, u.correo, u.telefono
         ORDER BY total_pedidos DESC, total_gastado DESC"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}
