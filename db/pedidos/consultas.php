<?php

require_once __DIR__ . '/../conexion.php';

function getOrderById(int $orderId): ?array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT p.*, u.nombre AS usuario_nombre, u.correo AS usuario_correo, m.numero_mesa
         FROM pedidos p
         JOIN usuarios u ON p.id_usuario = u.id_usuario
         LEFT JOIN mesas m ON p.id_mesa = m.id_mesa
         WHERE p.id_pedido = ? LIMIT 1'
    );
    $stmt->execute([$orderId]);
    return $stmt->fetch() ?: null;
}

function getOrderDetails(int $orderId): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT d.*, pl.nombre AS platillo_nombre, pl.categoria
         FROM detalle_pedido d
         JOIN platillos pl ON d.id_platillo = pl.id_platillo
         WHERE d.id_pedido = ?'
    );
    $stmt->execute([$orderId]);
    return $stmt->fetchAll();
}

function getUserOrders(int $userId): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT p.*, m.numero_mesa
         FROM pedidos p
         LEFT JOIN mesas m ON p.id_mesa = m.id_mesa
         WHERE p.id_usuario = ?
         ORDER BY p.fecha_pedido DESC'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function getAllOrders(?string $statusFilter = null, ?string $dateFrom = null, ?string $dateTo = null, ?int $limit = null): array
{
    $pdo = getDbConnection();
    $conditions = [];
    $params = [];

    if ($statusFilter !== null && $statusFilter !== '') {
        $conditions[] = 'p.estado = ?';
        $params[] = $statusFilter;
    }
    if ($dateFrom !== null && $dateFrom !== '') {
        $conditions[] = 'DATE(p.fecha_pedido) >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo !== null && $dateTo !== '') {
        $conditions[] = 'DATE(p.fecha_pedido) <= ?';
        $params[] = $dateTo;
    }

    $sql = 'SELECT p.*, u.nombre AS usuario_nombre, m.numero_mesa
            FROM pedidos p
            JOIN usuarios u ON p.id_usuario = u.id_usuario
            LEFT JOIN mesas m ON p.id_mesa = m.id_mesa';

    if (!empty($conditions)) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY p.fecha_pedido DESC';

    if ($limit !== null && $limit > 0) {
        $sql .= ' LIMIT ' . (int)$limit;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}
